<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class CalendarAndGalleryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ben;

    private User $carl;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->admin, $this->ben, $this->carl] = User::factory(3)->create();
        $this->family = Family::factory()->withMembers($this->admin, $this->ben, $this->carl)->create();
    }

    private function event(array $changes = []): array
    {
        return $changes + [
            'title' => 'Grillen', 'all_day' => false, 'starts_at' => '2027-06-05T16:00:00.000Z', 'ends_at' => '2027-06-05T19:00:00.000Z',
        ];
    }

    public function test_event_lifecycle_and_permissions(): void
    {
        $url = $this->url($this->family, 'kalender');
        $this->actingAs($this->ben)->post($url, $this->event())->assertSessionHasNoErrors();
        $event = $this->family->events()->sole();
        $this->assertSame('2027-06-05 16:00:00', $event->starts_at->utc()->format('Y-m-d H:i:s'));

        $this->actingAs($this->carl)->put("{$url}/{$event->id}", $this->event(['title' => 'Nein']))->assertForbidden();
        $this->delete("{$url}/{$event->id}")->assertForbidden();
        $this->actingAs($this->ben)->put("{$url}/{$event->id}", $this->event(['title' => 'Grillen am See']))->assertSessionHasNoErrors();
        $this->assertSame('Grillen am See', $event->fresh()->title);
        $this->get("{$url}?monat=2027-06")->assertInertia(fn (Page $page) => $page->has('events', 1)->where('events.0.can_edit', true));
        $this->get("{$url}?monat=2027-09")->assertInertia(fn (Page $page) => $page->has('events', 0));
        $this->actingAs($this->admin)->delete("{$url}/{$event->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($event);
    }

    public function test_all_day_events_keep_their_calendar_days(): void
    {
        $url = $this->url($this->family, 'kalender');
        $this->actingAs($this->ben)->post($url, $this->event(['all_day' => true, 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-03']));
        $this->get("{$url}?monat=2027-07")->assertInertia(fn (Page $page) => $page
            ->where('events.0.starts_at', '2027-07-01')->where('events.0.ends_at', '2027-07-03'));
        $this->post($url, $this->event(['ends_at' => '2027-06-05T15:00:00.000Z']))->assertSessionHasErrors('ends_at');
        $this->post($url, $this->event(['starts_at' => 'morgen']))->assertSessionHasErrors('starts_at');
    }

    public function test_calendar_shows_birthdays_of_this_family_only(): void
    {
        $this->ben->profile()->update(['birth_date' => '2000-06-10']);
        $stranger = User::factory()->create();
        $stranger->profile()->update(['birth_date' => '2000-06-10']);
        foreach ([$this->admin, $this->carl] as $user) {
            $user->profile()->update(['birth_date' => '1980-02-01']);
        }

        $this->actingAs($this->carl)->get($this->url($this->family, 'kalender?monat=2027-06'))
            ->assertInertia(fn (Page $page) => $page->has('birthdays', 1)
                ->where('birthdays.0.date', '2027-06-10')->where('birthdays.0.age', 27)->where('birthdays.0.name', $this->ben->first_name));
    }

    public function test_gallery_upload_caption_delete(): void
    {
        $url = $this->url($this->family, 'galerie');
        $id = $this->actingAs($this->ben)->postJson($url, ['photo' => UploadedFile::fake()->image('a.jpg', 800, 600)])->assertCreated()->json('id');
        $this->postJson($url, ['photo' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertUnprocessable();

        $this->actingAs($this->carl)->put("{$url}/{$id}", ['caption' => 'x'])->assertForbidden();
        $this->get($url)->assertInertia(fn (Page $page) => $page->has('photos', 1)->where('photos.0.can_edit', false));

        $this->actingAs($this->ben)->put("{$url}/{$id}", ['caption' => 'Am See'])->assertSessionHasNoErrors();
        // Löschen darf jedes Mitglied, auch fremde Fotos.
        $this->actingAs($this->carl)->delete("{$url}/{$id}")->assertSessionHasNoErrors();
        $this->assertDatabaseCount('gallery_photos', 0);
        $this->assertSame([], Storage::disk('media')->allFiles());
        // Galerie und Feed sind getrennt.
        $this->assertDatabaseCount('feed_messages', 0);
    }
}
