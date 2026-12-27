<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_email_needs_the_password(): void
    {
        $user = User::factory()->create();
        $data = ['first_name' => 'Neu', 'last_name' => 'Name', 'email' => 'neu@example.test', 'birth_date' => '1990-01-01', 'phone' => '+43 660 123', 'street' => null];
        $this->actingAs($user);

        $this->put('/user/profile-information', $data)->assertSessionHasErrors('current_password');
        $this->put('/user/profile-information', $data + ['current_password' => 'test-passwort'])->assertSessionHasNoErrors();
        $this->assertSame('neu@example.test', $user->fresh()->email);
        $this->assertSame('+43 660 123', $user->profile()->sole()->phone);
        $this->put('/user/profile-information', ['first_name' => 'Nochmal'] + $data)->assertSessionHasNoErrors();
    }

    public function test_address_is_stored_in_parts_and_shown_to_the_family(): void
    {
        [$user, $relative] = User::factory(2)->create();
        $family = Family::factory()->withMembers($user, $relative)->create();
        $data = ['first_name' => 'A', 'last_name' => 'B', 'email' => $user->email, 'birth_date' => '1990-01-01'];
        $address = ['street' => 'Hauptstraße', 'house_number' => '12a/3', 'postal_code' => '1010', 'city' => 'Wien'];
        $shown = fn () => $this->actingAs($relative)->get($this->url($family, "mitglieder/{$user->id}"))->inertiaProps('member.address');

        $this->actingAs($user)->put('/user/profile-information', $data + $address)->assertSessionHasNoErrors();
        $this->assertSame($address, $user->profile()->sole()->only(array_keys($address)));
        $this->assertSame("Hauptstraße 12a/3\n1010 Wien", $shown());

        $this->actingAs($user)->put('/user/profile-information', $data + ['street' => null, 'house_number' => null, 'postal_code' => null, 'city' => 'Graz']);
        $this->assertSame('Graz', $shown());
        $this->actingAs($user)->put('/user/profile-information', $data + ['postal_code' => '10<10'])->assertSessionHasErrors('postal_code');
    }

    public function test_avatar_is_square_and_only_visible_to_family(): void
    {
        [$user, $relative, $stranger] = User::factory(3)->create();
        $family = Family::factory()->withMembers($user, $relative)->create();
        $this->actingAs($user)->post('/konto/profilbild', ['photo' => UploadedFile::fake()->image('ich.jpg', 900, 1600)])->assertSessionHasNoErrors();
        $this->assertSame([512, 512], array_slice(getimagesize($user->fresh()->getFirstMedia('avatar')->getPath()), 0, 2));

        $url = $this->url($family, "mitglieder/{$user->id}/bild");
        $this->actingAs($relative)->get($url)->assertOk();
        $this->actingAs($stranger)->get($url)->assertNotFound();
    }

    public function test_deleting_an_account_removes_data_and_files(): void
    {
        [$user, $other] = User::factory(2)->create();
        $shared = Family::factory()->withMembers($other, $user)->create();
        $alone = Family::factory()->withMembers($user)->create();
        $chat = $this->chat($shared, $user, $other);
        $this->actingAs($user);
        $photo = fn () => UploadedFile::fake()->image('x.jpg', 200, 200);
        $this->post('/konto/profilbild', ['photo' => $photo()]);
        $this->postJson($this->url($shared, 'feed'), ['photos' => [$photo()]])->assertCreated();
        $this->postJson($this->url($shared, "chats/{$chat->id}"), ['photos' => [$photo()]])->assertCreated();
        $this->postJson($this->url($alone, 'galerie'), ['photo' => $photo()])->assertCreated();
        $kept = $shared->feedMessages()->create(['user_id' => $other->id, 'body' => 'bleibt']);

        $this->delete('/konto', ['password' => 'falsch'])->assertSessionHasErrors('password');
        $this->delete('/konto', ['password' => 'test-passwort'])->assertRedirect('/login');

        $this->assertGuest();
        $this->assertModelMissing($user);
        $this->assertModelMissing($alone);
        $this->assertModelExists($kept);
        $this->assertDatabaseCount('media', 0);
        $this->assertDatabaseCount('private_conversations', 0);
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_sole_admin_must_hand_over_first(): void
    {
        [$admin, $member] = User::factory(2)->create();
        $family = Family::factory()->withMembers($admin, $member)->create();
        $this->actingAs($admin)->delete('/konto', ['password' => 'test-passwort'])->assertSessionHasErrors('password');
        $this->assertModelExists($family);
    }

    public function test_export_contains_only_own_content(): void
    {
        [$user, $other] = User::factory(2)->create();
        $family = Family::factory()->withMembers($user, $other)->create();
        $chat = $this->chat($family, $user, $other);
        $family->feedMessages()->create(['user_id' => $user->id, 'body' => 'von-mir']);
        $family->feedMessages()->create(['user_id' => $other->id, 'body' => 'fremd-feed']);
        $chat->messages()->create(['user_id' => $user->id, 'body' => 'privat-von-mir']);
        $chat->messages()->create(['user_id' => $other->id, 'body' => 'fremd-privat']);
        $family->events()->create(['created_by' => $user->id, 'title' => 'mein-termin', 'starts_at' => now(), 'ends_at' => now()]);

        $this->actingAs($user)->get('/konto/daten')->assertOk()
            ->assertSee('von-mir')->assertSee('privat-von-mir')->assertSee('mein-termin')
            ->assertDontSee('fremd-feed')->assertDontSee('fremd-privat')->assertDontSee($user->password);
    }

    public function test_palette_is_validated_and_made_readable(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/konto/farbe', ['source' => 'favorite', 'color' => 'red;}'])->assertSessionHasErrors('color');
        $this->put('/konto/farbe', ['source' => 'favorite', 'color' => '#ffff00'])->assertSessionHasNoErrors();
        $this->assertSame(['#FFFF00', '#1A1D29'], array_values($user->palette()->sole()->only(['bubble_color', 'text_color'])));
    }

    public function test_pwa_files_and_security_headers(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}");
        }
        $this->assertFileExists(public_path('offline.html'));

        // `npm run dev` legt public/hot an, dann entfällt die CSP. Hier zählt der Normalbetrieb.
        $this->app->usePublicPath(storage_path('framework/testing'));
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy')->assertHeader('Referrer-Policy', 'same-origin');
    }

    public function test_profile_completion_grows_with_every_step(): void
    {
        [$user, $relative] = User::factory(2)->create();
        $family = Family::factory()->withMembers($user, $relative)->create();
        $user->profile()->update(['phone' => null, 'street' => null, 'house_number' => null, 'postal_code' => null, 'city' => null]);
        $data = ['first_name' => 'A', 'last_name' => 'B', 'email' => $user->email, 'birth_date' => '1990-01-01'];
        $percent = function () use ($user, $family): int {
            $account = $this->actingAs($user->fresh())->get('/konto')->inertiaProps('completion');
            $this->assertSame($account, $this->get($this->url($family, 'feed'))->inertiaProps('completion'));

            return $account['percent'];
        };
        $this->assertSame(40, $percent());

        $this->put('/user/profile-information', $data + ['phone' => '+43 660 123', 'city' => 'Wien']);
        $this->assertSame('Dein Profil ist gespeichert.', $this->get('/konto')->inertiaProps('flash.status'));
        $this->assertSame(60, $percent());
        // Eine Straße ist nicht nötig, der Ort allein reicht aber nicht.
        $this->put('/user/profile-information', $data + ['phone' => '+43 660 123', 'house_number' => '12', 'postal_code' => '1010', 'city' => 'Wien']);
        $this->assertSame(80, $percent());
        $this->post('/konto/profilbild', ['photo' => UploadedFile::fake()->image('ich.jpg', 600, 600)]);
        $this->assertSame(100, $percent());
        $this->delete('/konto/profilbild');
        $this->assertSame(80, $percent());
        $this->assertStringNotContainsString('completion', $this->actingAs($relative)->get($this->url($family, "mitglieder/{$user->id}"))->getContent());
    }
}
