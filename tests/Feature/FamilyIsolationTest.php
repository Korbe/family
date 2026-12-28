<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Services\FamilyMembers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Page;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

/** Ben ist in A und B, Anna nur in A, Carl nur in B. */
class FamilyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private User $ben;

    private User $carl;

    private Family $a;

    private Family $b;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->anna, $this->ben, $this->carl] = User::factory(3)->create();
        $this->a = Family::factory()->withMembers($this->anna, $this->ben)->create();
        $this->b = Family::factory()->withMembers($this->carl, $this->ben)->create();
    }

    public function test_every_family_route_rejects_outsiders(): void
    {
        $message = $this->b->feedMessages()->create(['user_id' => $this->carl->id, 'body' => 'geheim']);
        $event = $this->b->events()->create(['created_by' => $this->carl->id, 'title' => 'x', 'starts_at' => now(), 'ends_at' => now()]);
        $photo = $this->b->photos()->create(['user_id' => $this->carl->id]);
        $chat = $this->chat($this->b, $this->ben, $this->carl);
        $private = $chat->messages()->create(['user_id' => $this->carl->id, 'body' => 'geheim']);
        $album = $this->b->albums()->create(['name' => 'x', 'created_by' => $this->carl->id]);
        $parameters = [
            'family' => $this->b->ulid, 'feedMessage' => $message->id, 'event' => $event->id, 'photo' => $photo->id, 'album' => $album->id,
            'conversation' => $chat->id, 'message' => $private->id, 'member' => $this->carl->id, 'media' => 1, 'size' => 'thumb', 'invitation' => 1,
        ];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'familie/{family}')) {
                continue;
            }
            $this->assertContains('family', $route->gatherMiddleware(), $route->uri());
            $uri = preg_replace_callback('/{(\w+)}/', fn ($match) => $parameters[$match[1]], $route->uri());
            $method = $route->methods()[0];
            $this->actingAs($this->anna)->json($method, $uri)->assertNotFound();
            $checked++;
        }

        $this->assertGreaterThan(30, $checked);
        $this->assertModelExists($this->b);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get($this->url($this->a, 'feed'))->assertRedirect('/login');
    }

    public function test_records_of_another_family_cannot_be_reached_through_the_own_family_url(): void
    {
        $message = $this->b->feedMessages()->create(['user_id' => $this->carl->id, 'body' => 'x']);
        $event = $this->b->events()->create(['created_by' => $this->ben->id, 'title' => 'x', 'starts_at' => now(), 'ends_at' => now()]);
        $photo = $this->b->photos()->create(['user_id' => $this->ben->id]);
        $chat = $this->chat($this->b, $this->ben, $this->carl);
        $album = $this->b->albums()->create(['name' => 'x', 'created_by' => $this->ben->id]);
        $own = $this->a->photos()->create(['user_id' => $this->ben->id]);

        // Ben ist in beiden Familien. Trotzdem darf Familie A nichts aus B ausliefern.
        $this->actingAs($this->ben);
        $this->putJson($this->url($this->a, "feed/{$message->id}/like"))->assertNotFound();
        $this->putJson($this->url($this->a, "feed/{$message->id}"), ['body' => 'x'])->assertNotFound();
        $this->deleteJson($this->url($this->a, "kalender/{$event->id}"))->assertNotFound();
        $this->deleteJson($this->url($this->a, "galerie/{$photo->id}"))->assertNotFound();
        $this->get($this->url($this->a, "galerie/alben/{$album->id}"))->assertNotFound();
        $this->deleteJson($this->url($this->a, "galerie/alben/{$album->id}"))->assertNotFound();
        $this->putJson($this->url($this->a, "galerie/{$photo->id}/platz"), ['album_id' => null, 'after' => null])->assertNotFound();
        $this->putJson($this->url($this->a, "galerie/{$own->id}/platz"), ['album_id' => $album->id, 'after' => null])->assertJsonValidationErrors('album_id');
        $this->putJson($this->url($this->a, "galerie/{$own->id}/platz"), ['album_id' => null, 'after' => $photo->id])->assertJsonValidationErrors('after');
        $this->getJson($this->url($this->a, "galerie/aeltere?before={$photo->id}"))->assertNotFound();
        $this->postJson($this->url($this->a, 'galerie'), ['photo' => UploadedFile::fake()->image('x.jpg'), 'album_id' => $album->id])->assertJsonValidationErrors('album_id');
        $this->get($this->url($this->a, "chats/{$chat->id}"))->assertNotFound();
        $this->get($this->url($this->a, "mitglieder/{$this->carl->id}"))->assertNotFound();
        $this->get($this->url($this->a, "mitglieder/{$this->carl->id}/bild"))->assertNotFound();
        $this->post($this->url($this->a, 'chats'), ['member_id' => $this->carl->id])->assertSessionHasErrors('member_id');
    }

    public function test_switching_the_family_exchanges_all_content(): void
    {
        foreach ([$this->a, $this->b] as $family) {
            $family->feedMessages()->create(['user_id' => $this->ben->id, 'body' => "Feed {$family->name}"]);
            $family->events()->create(['created_by' => $this->ben->id, 'title' => "Termin {$family->name}", 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
            $family->systemNotifications()->create(['user_id' => $this->ben->id, 'type' => 'birthday', 'dedupe_key' => 'x', 'body' => "Hinweis {$family->name}"]);
        }
        $this->actingAs($this->ben);

        foreach ([[$this->a, $this->b], [$this->b, $this->a]] as [$active, $other]) {
            foreach (['feed', 'kalender', 'mitglieder', 'galerie', 'chats', 'einstellungen'] as $path) {
                $props = $this->get($this->url($active, $path))->assertOk()->inertiaProps();
                $this->assertSame($active->ulid, $props['family']['id']);
                $this->assertCount(2, $props['families']);
                unset($props['families']);
                $this->assertStringNotContainsString($other->name, json_encode($props, JSON_UNESCAPED_UNICODE), $path);
            }
            $this->get('/')->assertRedirect($this->url($active, 'feed'));
        }

        $this->get($this->url($this->a, 'mitglieder'))->assertInertia(fn (Page $page) => $page
            ->has('members', 2)
            ->where('members', fn ($members) => ! $members->pluck('id')->contains($this->carl->id)));
    }

    public function test_media_is_private_and_bound_to_its_family(): void
    {
        $this->actingAs($this->carl)->postJson($this->url($this->b, 'galerie'), ['photo' => UploadedFile::fake()->image('x.jpg', 900, 600)])->assertCreated();
        $media = Media::sole();
        $this->assertSame('media', $media->disk);

        $this->get($this->url($this->b, "medien/{$media->id}/thumb"))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->ben)->get($this->url($this->b, "medien/{$media->id}/original"))->assertOk();
        // Richtiges Medium, falsche Familie in der Adresse
        $this->actingAs($this->ben)->get($this->url($this->a, "medien/{$media->id}/original"))->assertNotFound();
        $this->actingAs($this->anna)->get($this->url($this->a, "medien/{$media->id}/original"))->assertNotFound();
    }

    public function test_leaving_ends_access_immediately(): void
    {
        $this->actingAs($this->ben)->delete($this->url($this->a, 'mitgliedschaft'))->assertRedirect('/');
        $this->get($this->url($this->a, 'feed'))->assertNotFound();
        $this->get('/')->assertRedirect($this->url($this->b, 'feed'));
    }

    public function test_members_cannot_manage_and_last_admin_stays(): void
    {
        $this->actingAs($this->ben);
        $this->put($this->url($this->a, 'einstellungen'), ['name' => 'Gekapert'])->assertForbidden();
        $this->post($this->url($this->a, 'einladungen'))->assertForbidden();
        $this->put($this->url($this->a, "mitglieder/{$this->ben->id}"), ['role' => 'admin'])->assertForbidden();
        $this->delete($this->url($this->a, "mitglieder/{$this->anna->id}"))->assertForbidden();
        $this->delete("/familie/{$this->a->ulid}", ['name' => $this->a->name])->assertForbidden();

        $this->actingAs($this->anna)->delete($this->url($this->a, 'mitgliedschaft'))->assertSessionHasErrors('role');
        $this->put($this->url($this->a, "mitglieder/{$this->ben->id}"), ['role' => 'admin'])->assertSessionHasNoErrors();
        $this->delete($this->url($this->a, 'mitgliedschaft'))->assertSessionHasNoErrors();
        $this->assertNull($this->anna->membershipIn($this->a->id));
    }

    public function test_profile_shows_no_payment_or_internal_fields(): void
    {
        $member = $this->actingAs($this->ben)->get($this->url($this->a, "mitglieder/{$this->anna->id}"))->inertiaProps('member');
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'first_name', 'initials', 'palette', 'avatar', 'email', 'birth_date', 'phone', 'address', 'is_admin', 'is_me'],
            array_keys($member),
        );
    }

    public function test_only_the_super_admin_invites_and_withdraws_in_the_own_family(): void
    {
        $founder = fn (Family $family) => $family->memberships()->where('role', 'admin')->firstOrFail()->user;
        $admin = $founder($this->a);
        [$own] = app(FamilyMembers::class)->invite($this->a, $admin, 'mia@example.test');
        [$foreign] = app(FamilyMembers::class)->invite($this->b, $founder($this->b), null);

        // Verwalten allein reicht nicht, einladen darf nur der Super-Admin.
        $this->actingAs($admin)->post($this->url($this->a, 'einladungen'))->assertForbidden();
        $this->delete($this->url($this->a, "einladungen/{$own->id}"))->assertForbidden();
        $this->get($this->url($this->a, 'einstellungen'))->assertInertia(fn (Page $page) => $page->has('invitations', 0)->where('family.can_invite', false));

        $admin->forceFill(['is_super_admin' => true])->save();
        $this->get($this->url($this->a, 'einstellungen'))->assertInertia(fn (Page $page) => $page->has('invitations', 1)->where('family.can_invite', true));
        $this->actingAs($admin)->delete($this->url($this->a, "einladungen/{$foreign->id}"))->assertNotFound();
        $this->assertModelExists($foreign);
        $this->delete($this->url($this->a, "einladungen/{$own->id}"))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertModelMissing($own);
    }
}
