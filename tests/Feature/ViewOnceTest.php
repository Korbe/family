<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\FeedMessage;
use App\Models\User;
use App\Notifications\FeedMessagePosted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class ViewOnceTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private User $ben;

    private User $carl;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->anna, $this->ben, $this->carl] = User::factory(3)->create();
        $this->family = Family::factory()->withMembers($this->anna, $this->ben, $this->carl)->create();
    }

    private function box(string $name, string $content): string
    {
        return pack('N', strlen($content) + 8).$name.$content;
    }

    /** Kleinste gültige Datei: hochkant gefilmt, mit Aufnahmeort an allen üblichen Stellen. */
    private function video(string $name = 'film.mp4'): UploadedFile
    {
        $matrix = pack('N9', 0, 0x10000, 0, 0xFFFF0000, 0, 0, 0, 0, 0x40000000);
        $track = fn (string $type, string $extra = '') => $this->box('trak',
            $this->box('tkhd', str_repeat("\0", 40).$matrix.pack('N2', 1920 << 16, 1080 << 16))
            .$this->box('mdia', $this->box('hdlr', str_repeat("\0", 8).$type.str_repeat("\0", 13)))
            .$extra);
        $place = $this->box("\xA9xyz", 'GEHEIMER-ORT');

        return UploadedFile::fake()->createWithContent($name, $this->box('ftyp', "isom\0\0\2\0isommp42")
            .$this->box('moov', $track('vide', $this->box('udta', $place)).$track('meta', $this->box('stbl', 'GEHEIMER-ORT')).$this->box('udta', $place).$this->box('meta', 'GEHEIMER-ORT'))
            .$this->box('mdat', 'BILDDATEN').$this->box('sefd', 'GEHEIMER-ORT').'GEHEIMER-ORT');
    }

    private function publish(User $user, string $url, array $data): array
    {
        return $this->actingAs($user)->postJson($url, $data)->assertCreated()->json();
    }

    public function test_video_loses_its_location_and_can_be_seeked(): void
    {
        $url = $this->url($this->family, 'feed');
        $photo = $this->publish($this->anna, $url, ['photos' => [$this->video()]])['photos'][0];

        $this->assertTrue($photo['video']);
        $this->assertSame([1080, 1920], [$photo['width'], $photo['height']]);
        $content = file_get_contents(Media::sole()->getPath());
        $this->assertStringNotContainsString('GEHEIMER-ORT', $content);
        $this->assertStringContainsString('BILDDATEN', $content);
        // Verweise auf die Bilddaten zählen ab Dateianfang.
        $this->assertSame(strpos($this->video()->getContent(), 'BILDDATEN'), strpos($content, 'BILDDATEN'));
        $this->actingAs($this->ben)->get($photo['url'], ['Range' => 'bytes=0-3'])->assertStatus(206)->assertHeader('Content-Type', 'video/mp4');
        $this->assertSame([], glob(storage_path('app/private/tmp/*')));
    }

    public function test_broken_large_and_multiple_videos_are_rejected(): void
    {
        $this->actingAs($this->anna);
        $url = $this->url($this->family, 'feed');
        $this->postJson($url, ['photos' => [UploadedFile::fake()->createWithContent('a.mp4', $this->box('ftyp', 'isom0000').'<?php')]])->assertUnprocessable();
        $this->postJson($url, ['photos' => [$this->video(), $this->video()]])->assertJsonValidationErrors('photos');
        $this->postJson($this->url($this->family, 'galerie'), ['photo' => $this->video()])->assertJsonValidationErrors('photo');
        config(['family.uploads.max_video_kilobytes' => 0]);
        $this->postJson($url, ['photos' => [$this->video()]])->assertUnprocessable();
        $this->assertDatabaseCount('feed_messages', 0);
        $this->assertSame([], glob(storage_path('app/private/tmp/*')));
    }

    public function test_feed_media_opens_once_per_person_and_disappears_when_all_have_seen_it(): void
    {
        $url = $this->url($this->family, 'feed');
        $this->actingAs($this->anna)->postJson($url, ['body' => 'x', 'view_once' => '1'])->assertJsonValidationErrors('photos');
        $message = $this->publish($this->anna, $url, ['view_once' => '1', 'photos' => [$this->video(), UploadedFile::fake()->image('a.jpg', 40, 40)]]);
        $this->assertSame(['state' => 'own', 'label' => 'Video', 'seen' => 0, 'of' => 2], $message['once']);
        $this->assertSame([], $message['photos']);
        $open = "{$url}/{$message['id']}/ansehen";
        $close = "{$url}/{$message['id']}/angesehen";
        $media = Media::orderBy('id')->get();
        $files = $media->flatMap(fn ($item) => [$this->url($this->family, "medien/{$item->id}/original"), $this->url($this->family, "medien/{$item->id}/thumb")]);

        // Ohne Öffnen bekommt niemand die Dateien, auch nicht über eine geratene Adresse.
        foreach ([$this->anna, $this->ben] as $person) {
            $files->each(fn ($file) => $this->actingAs($person)->get($file)->assertNotFound());
        }
        $this->actingAs($this->anna)->postJson($open)->assertForbidden();

        $this->actingAs($this->ben)->get($url)->assertInertia(fn (Page $page) => $page
            ->where('timeline.items.0.once', ['label' => 'Video', 'state' => 'new'])->where('timeline.items.0.photos', []));
        $photos = $this->postJson($open)->assertOk()->json('photos');
        $this->assertCount(2, $photos);
        $this->assertStringContainsString('no-store', $this->get($photos[0]['url'])->assertOk()->headers->get('Cache-Control'));
        $this->get($files[3])->assertNotFound();
        $this->postJson($open)->assertStatus(410);
        $this->actingAs($this->carl)->get($photos[0]['url'])->assertNotFound();

        $this->actingAs($this->ben)->postJson($close)->assertNoContent();
        $this->get($photos[0]['url'])->assertNotFound();
        $this->postJson($open)->assertStatus(410);
        $this->assertNotSame([], Storage::disk('media')->allFiles());
        $this->actingAs($this->anna)->getJson("{$url}/neu?after={$message['id']}&after_notice=0")->assertJsonPath('recent.0.once.seen', 1);

        $this->actingAs($this->carl)->postJson($open)->assertOk();
        $this->postJson($close)->assertNoContent();
        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->actingAs($this->anna)->getJson("{$url}/neu?after={$message['id']}&after_notice=0")
            ->assertJsonPath('recent.0.once', ['state' => 'own', 'label' => null, 'seen' => 2, 'of' => 2]);
    }

    public function test_private_media_disappears_after_the_other_person_looked(): void
    {
        $chat = $this->chat($this->family, $this->ben, $this->carl);
        $url = $this->url($this->family, "chats/{$chat->id}");
        $id = $this->publish($this->ben, $url, ['view_once' => '1', 'photos' => [UploadedFile::fake()->image('a.jpg', 40, 40)]])['id'];

        $this->actingAs($this->anna)->postJson("{$url}/{$id}/ansehen")->assertNotFound();
        $this->actingAs($this->carl)->get($this->url($this->family, 'chats'))->assertInertia(fn (Page $page) => $page->where('conversations.0.preview.text', 'Einmal ansehen'));
        $this->get($this->postJson("{$url}/{$id}/ansehen")->assertOk()->json('photos.0.url'))->assertOk();
        $this->postJson("{$url}/{$id}/angesehen")->assertNoContent();

        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->getJson("{$url}/neu?after={$id}")->assertJsonPath('recent.0.once.state', 'seen');
    }

    public function test_scheduler_removes_what_was_left_open_or_never_opened(): void
    {
        $chat = $this->chat($this->family, $this->ben, $this->carl);
        $url = $this->url($this->family, "chats/{$chat->id}");
        $data = fn () => ['view_once' => '1', 'photos' => [UploadedFile::fake()->image('a.jpg', 40, 40)]];
        $left = $this->publish($this->ben, $url, $data())['id'];
        $photo = $this->actingAs($this->carl)->postJson("{$url}/{$left}/ansehen")->json('photos.0.url');
        $unopened = $this->publish($this->anna, $this->url($this->family, 'feed'), $data())['id'];
        $normal = $this->publish($this->anna, $this->url($this->family, 'feed'), ['photos' => [UploadedFile::fake()->image('b.jpg', 40, 40)]])['id'];

        $this->artisan('family:purge-viewed');
        $this->assertDatabaseCount('media', 3);
        $this->travel(16)->minutes();
        $this->actingAs($this->carl)->get($photo)->assertNotFound();
        $this->artisan('family:purge-viewed');
        $this->assertDatabaseCount('media', 2);

        $this->travel(15)->days();
        $this->artisan('family:purge-viewed');
        $this->assertSame($normal, Media::sole()->model_id);
        $this->getJson($this->url($this->family, "feed/neu?after={$normal}&after_notice=0"))->assertJsonPath('recent.0.once.state', 'gone');
        $this->postJson($this->url($this->family, "feed/{$unopened}/ansehen"))->assertStatus(410);
    }

    public function test_push_does_not_give_the_content_away(): void
    {
        $this->publish($this->anna, $this->url($this->family, 'feed'), ['view_once' => '1', 'photos' => [$this->video()]]);
        $push = json_encode((new FeedMessagePosted(FeedMessage::sole(), $this->family))->toWebPush()->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('hat etwas zum einmal Ansehen geteilt', $push);
    }
}
