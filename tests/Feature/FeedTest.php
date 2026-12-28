<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\FeedMessage;
use App\Models\User;
use App\Notifications\BirthdayReminder;
use App\Notifications\FeedMessagePosted;
use App\Notifications\InvitedToFamily;
use App\Notifications\PrivateMessageReceived;
use App\Notifications\WichtelComplete;
use App\Notifications\WichtelDrawn;
use App\Notifications\WichtelStarted;
use App\Services\DataEraser;
use App\Services\FamilyMembers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private User $ben;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->anna, $this->ben] = User::factory(2)->create();
        $this->family = Family::factory()->withMembers($this->anna, $this->ben)->create();
    }

    private function message(User $author, string $body, int $minutesAgo = 0): FeedMessage
    {
        $message = $this->family->feedMessages()->make(['user_id' => $author->id, 'body' => $body]);
        $message->created_at = now()->subMinutes($minutesAgo);
        $message->save();

        return $message;
    }

    public function test_feed_is_chronological_and_uses_the_authors_colors(): void
    {
        $this->anna->palette()->update(['bubble_color' => '#C2255C', 'text_color' => '#FFFFFF']);
        $this->ben->palette()->update(['bubble_color' => '#FFD84D', 'text_color' => '#1A1D29']);
        $this->message($this->anna, 'eins', 3);
        $this->message($this->ben, 'zwei', 2);
        $this->message($this->anna, 'drei', 1);

        $items = $this->actingAs($this->ben)->get($this->url($this->family, 'feed'))->inertiaProps('timeline.items');
        $this->assertSame(['eins', 'zwei', 'drei'], array_column($items, 'body'));
        $this->assertSame(['#C2255C', '#FFD84D', '#C2255C'], array_map(fn ($item) => $item['author']['palette']['bubble'], $items));
    }

    public function test_older_messages_load_in_pages_without_gaps(): void
    {
        foreach (range(1, 95) as $number) {
            $this->message($this->anna, (string) $number, 200 - $number);
        }
        $this->actingAs($this->ben);
        $page = $this->get($this->url($this->family, 'feed'))->inertiaProps('timeline');
        $seen = array_column($page['items'], 'body');
        while ($page['has_more']) {
            $page = $this->getJson($this->url($this->family, 'feed/aeltere?before='.$page['items'][0]['id']))->assertOk()->json();
            $seen = [...array_column($page['items'], 'body'), ...$seen];
        }
        $this->assertSame(array_map(strval(...), range(1, 95)), $seen);
    }

    public function test_query_count_does_not_grow_with_messages(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->ben)->get($this->url($this->family, 'feed'))->assertOk();

            return count(DB::getQueryLog());
        };
        $this->message($this->anna, 'a');
        $this->message($this->ben, 'b');
        $count(); // Erster Aufruf merkt sich zusätzlich die Familie.
        $few = $count();
        foreach (range(1, 30) as $number) {
            $this->message($number % 2 ? $this->anna : $this->ben, 'x');
        }
        $this->assertSame($few, $count());
    }

    public function test_photo_is_reencoded_without_metadata(): void
    {
        $source = imagecreatetruecolor(3000, 1500);
        ob_start();
        imagejpeg($source);
        $jpeg = ob_get_clean();
        $exif = "Exif\0\0GEHEIMER-ORT";
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);

        $response = $this->actingAs($this->anna)->postJson($this->url($this->family, 'feed'), [
            'body' => 'Schau', 'photos' => [UploadedFile::fake()->createWithContent('urlaub.jpg', $jpeg)],
        ])->assertCreated();

        $this->assertSame('Schau', $response->json('body'));
        $this->assertSame([2560, 1280], [$response->json('photos.0.width'), $response->json('photos.0.height')]);
        $media = Media::sole();
        $this->assertStringNotContainsString('GEHEIMER-ORT', file_get_contents($media->getPath()));
        $this->assertStringNotContainsString('urlaub', $media->file_name);
        $this->assertFileExists($media->getPath('thumb'));
        $this->assertSame([], glob(storage_path('app/private/tmp/*')));
    }

    public function test_gif_keeps_its_animation(): void
    {
        $gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH/C05FVFNDQVBFMi4wAwEAAAAh+QQACgAAACwAAAAAAQABAAACAkQBACH5BAAKAAAALAAAAAABAAEAAAICTAEAOw==');
        $photo = $this->actingAs($this->anna)->postJson($this->url($this->family, 'feed'), [
            'photos' => [UploadedFile::fake()->createWithContent('lustig.gif', $gif)],
        ])->assertCreated()->json('photos.0');

        $this->assertTrue($photo['gif']);
        $this->assertSame($photo['url'], $photo['thumb']);
        $this->assertSame($gif, file_get_contents(Media::sole()->getPath()));
        $this->get($photo['url'])->assertOk()->assertHeader('Content-Type', 'image/gif');
    }

    public function test_dangerous_and_empty_uploads_are_rejected(): void
    {
        $this->actingAs($this->anna);
        $url = $this->url($this->family, 'feed');
        $this->postJson($url, [])->assertUnprocessable();
        $this->postJson($url, ['body' => '   '])->assertUnprocessable();
        $files = [
            UploadedFile::fake()->createWithContent('bild.jpg', '<?php system("id");'),
            UploadedFile::fake()->createWithContent('bild.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
        ];
        foreach ($files as $file) {
            $this->postJson($url, ['photos' => [$file]])->assertUnprocessable();
        }
        $this->assertDatabaseCount('feed_messages', 0);
        $this->assertSame([], Storage::disk('media')->allFiles());
    }

    public function test_likes_toggle_and_count_once(): void
    {
        $message = $this->message($this->anna, 'hallo');
        $url = $this->url($this->family, "feed/{$message->id}/like");
        $this->actingAs($this->ben);
        $this->putJson($url)->assertJson(['likes' => 1, 'liked' => true]);
        $this->putJson($url)->assertJson(['likes' => 1, 'liked' => true]);
        $this->actingAs($this->anna)->getJson($this->url($this->family, 'feed/neu?after=0&after_notice=0'))
            ->assertJsonPath('recent.0', ['id' => $message->id, 'likes' => 1, 'liked' => false]);
        $this->actingAs($this->ben)->deleteJson($url)->assertJson(['likes' => 0, 'liked' => false]);
    }

    public function test_updates_and_unread_counter(): void
    {
        $old = $this->message($this->anna, 'alt', 10);
        $new = $this->message($this->anna, 'neu', 5);
        $this->actingAs($this->ben);
        $this->getJson($this->url($this->family, "feed/neu?after={$old->id}&after_notice=0"))
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.body', 'neu')->assertJsonPath('unread.feed', 2);
        $this->postJson($this->url($this->family, 'feed/gelesen'), ['id' => $new->id])->assertOk();
        $this->getJson($this->url($this->family, "feed/neu?after={$new->id}&after_notice=0"))->assertJsonPath('unread.feed', 0);
    }

    public function test_push_goes_to_subscribed_members_except_the_author(): void
    {
        $this->fakePush();
        $carl = User::factory()->create();
        $muted = User::factory()->create();
        $stranger = User::factory()->create();
        foreach ([$carl, $muted] as $user) {
            $this->family->memberships()->create(['user_id' => $user->id, 'push_feed' => $user !== $muted]);
        }
        foreach ([$this->anna, $this->ben, $muted, $stranger] as $index => $user) {
            $user->updatePushSubscription("https://fcm.googleapis.com/{$index}", 'key', 'auth');
        }

        $this->actingAs($this->anna)->postJson($this->url($this->family, 'feed'), ['body' => 'Hallo'])->assertCreated();

        Notification::assertSentTo($this->ben, FeedMessagePosted::class, function (FeedMessagePosted $push) {
            $payload = $push->toWebPush()->toArray();

            return $payload['title'] === $this->family->name
                && $payload['body'] === "{$this->anna->first_name}: Hallo"
                && $payload['data']['url'] === $this->url($this->family, 'feed');
        });
        // Carl hat kein Gerät, "muted" hat Feed-Push für diese Familie abgeschaltet.
        Notification::assertNotSentTo([$this->anna, $carl, $muted, $stranger], FeedMessagePosted::class);
    }

    public function test_every_notification_survives_the_queue(): void
    {
        $message = $this->message($this->anna, 'Hallo');
        $notifications = [
            new FeedMessagePosted($message, $this->family),
            new PrivateMessageReceived($this->chat($this->family, $this->anna, $this->ben), $this->family, 'Anna'),
            new BirthdayReminder($this->family, 'Bald'),
            new WichtelDrawn($this->family),
            new WichtelStarted($this->family),
            new WichtelComplete($this->family),
        ];
        foreach ($notifications as $notification) {
            $restored = unserialize(serialize($notification));
            $this->assertEquals($notification->toWebPush()->toArray(), $restored->toWebPush()->toArray());
        }
        $invitation = unserialize(serialize(new InvitedToFamily('Muster', 'Anna', 'https://example.test/x', ['bubble' => '#FFD84D', 'text' => '#1A1D29', 'accent' => '#7A6825'])));
        $this->assertSame('https://example.test/x', $invitation->toMail()->actionUrl);
    }

    public function test_push_is_dropped_when_membership_ends_before_sending(): void
    {
        $push = new FeedMessagePosted($this->message($this->anna, 'x'), $this->family);
        $this->assertTrue($push->shouldSend($this->ben));
        $this->ben->memberships()->delete();
        $this->assertFalse($push->shouldSend($this->ben));
    }

    public function test_push_subscription_only_accepts_known_services(): void
    {
        $keys = ['keys' => ['p256dh' => 'a', 'auth' => 'b']];
        $this->actingAs($this->anna);
        foreach (['https://intern.example/x', 'http://fcm.googleapis.com/x', 'https://fcm.googleapis.com.evil.test/x', 'https://127.0.0.1/x'] as $endpoint) {
            $this->postJson('/push', ['endpoint' => $endpoint] + $keys)->assertUnprocessable();
        }
        $this->postJson('/push', ['endpoint' => 'https://web.push.apple.com/abc'] + $keys)->assertCreated();
        $this->actingAs($this->ben)->postJson('/push', ['endpoint' => 'https://web.push.apple.com/abc'] + $keys)->assertCreated();
        // Dasselbe Gerät gehört danach nur noch dem zuletzt angemeldeten Konto.
        $this->assertSame(0, $this->anna->pushSubscriptions()->count());
        $this->deleteJson('/push', ['endpoint' => 'https://web.push.apple.com/abc'])->assertNoContent();
        $this->assertSame(0, $this->ben->pushSubscriptions()->count());
    }

    public function test_only_the_author_deletes_a_message_with_photos_and_likes(): void
    {
        $url = $this->url($this->family, 'feed');
        $id = $this->actingAs($this->ben)->postJson($url, ['body' => 'Hoppla', 'photos' => [UploadedFile::fake()->image('a.jpg', 40, 40)]])->assertCreated()->json('id');
        $kept = $this->message($this->ben, 'bleibt');

        // Anna verwaltet die Familie und darf trotzdem nicht.
        $this->actingAs($this->anna)->putJson("{$url}/{$id}/like")->assertOk();
        $this->deleteJson("{$url}/{$id}")->assertForbidden();
        $this->actingAs($this->ben)->deleteJson("{$url}/{$id}")->assertOk();

        $this->assertSame([$kept->id], $this->family->feedMessages()->pluck('id')->all());
        $this->assertDatabaseCount('feed_likes', 0);
        $this->assertSame([], Storage::disk('media')->allFiles());
        // Daran erkennen offene Feeds anderer, dass die Nachricht weg ist.
        $present = $this->actingAs($this->anna)->getJson("{$url}/neu?after={$kept->id}&after_notice=0")->assertOk()->json('recent');
        $this->assertSame([$kept->id], array_column($present, 'id'));
    }

    public function test_only_the_author_edits_a_message_and_others_see_the_change(): void
    {
        $url = $this->url($this->family, 'feed');
        $message = $this->message($this->ben, 'Treffen um 8');
        $this->actingAs($this->anna)->putJson("{$url}/{$message->id}", ['body' => 'x'])->assertForbidden();

        $this->actingAs($this->ben)->putJson("{$url}/{$message->id}", ['body' => 'Treffen um 9'])->assertOk()
            ->assertJsonPath('body', 'Treffen um 9')->assertJsonPath('edited_at', fn ($at) => $at !== null);
        $this->putJson("{$url}/{$message->id}", ['body' => ''])->assertJsonValidationErrors('body');
        $this->putJson("{$url}/{$message->id}", ['body' => str_repeat('x', 4001)])->assertJsonValidationErrors('body');

        // Offene Feeds anderer bekommen den neuen Text mit der nächsten Abfrage.
        $this->actingAs($this->anna)->getJson("{$url}/neu?after={$message->id}&after_notice=0")->assertJsonPath('recent.0.body', 'Treffen um 9');
    }

    public function test_a_photo_message_may_lose_its_text(): void
    {
        $url = $this->url($this->family, 'feed');
        $id = $this->actingAs($this->ben)->postJson($url, ['body' => 'Text', 'photos' => [UploadedFile::fake()->image('a.jpg', 40, 40)]])->json('id');
        $this->putJson("{$url}/{$id}", ['body' => ''])->assertOk()->assertJsonPath('body', null)->assertJsonCount(1, 'photos');
    }

    public function test_joining_is_announced_to_everyone_and_forgotten_with_the_account(): void
    {
        $carl = User::factory()->create(['first_name' => 'Carl', 'last_name' => 'Neu']);
        $join = function () use ($carl) {
            [, $token] = app(FamilyMembers::class)->invite($this->family, $this->anna, null);
            $this->actingAs($carl)->post("/einladung/{$token}")->assertRedirect($this->url($this->family, 'feed'));
        };
        $notices = fn (User $user) => $this->actingAs($user)->get($this->url($this->family, 'feed'))->inertiaProps('timeline.items');
        $join();

        foreach ([$this->anna, $this->ben] as $member) {
            $this->assertSame([['Carl Neu ist der Familie beigetreten.', true]], array_map(fn ($item) => [$item['body'], $item['shared']], $notices($member)));
        }
        $this->assertSame(['Willkommen! Du bist jetzt dabei.'], array_column($notices($carl), 'body'));
        $this->assertDatabaseCount('feed_messages', 0);

        // Wer schon dabei ist, löst mit einem weiteren Link nichts aus. Ein erneuter Beitritt zählt wieder.
        $join();
        $this->assertCount(1, $notices($this->ben));
        $this->actingAs($carl)->delete($this->url($this->family, 'mitgliedschaft'));
        $this->app['auth']->forgetGuards();
        $join();
        $this->assertCount(2, $notices($this->ben));

        app(DataEraser::class)->deleteUser($carl->fresh());
        $this->assertCount(0, $notices($this->ben));
    }
}
