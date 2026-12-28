<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\PrivateConversation;
use App\Models\User;
use App\Notifications\PrivateMessageReceived;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Page;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class PrivateChatTest extends TestCase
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

    public function test_two_people_share_exactly_one_chat_per_family(): void
    {
        $this->actingAs($this->ben)->post($this->url($this->family, 'chats'), ['member_id' => $this->carl->id]);
        $this->actingAs($this->carl)->post($this->url($this->family, 'chats'), ['member_id' => $this->ben->id]);
        $this->assertSame(1, PrivateConversation::count());
        $this->post($this->url($this->family, 'chats'), ['member_id' => $this->carl->id])->assertSessionHasErrors('member_id');
    }

    public function test_messages_stay_between_the_two(): void
    {
        $this->fakePush();
        $this->carl->updatePushSubscription('https://fcm.googleapis.com/c', 'k', 'a');
        $chat = $this->chat($this->family, $this->ben, $this->carl);
        $url = $this->url($this->family, "chats/{$chat->id}");

        $this->actingAs($this->ben)->postJson($url, [
            'body' => 'Überraschung planen', 'photos' => [UploadedFile::fake()->image('g.png', 300, 200)],
        ])->assertCreated()->assertJsonMissingPath('likes');
        $media = Media::sole();

        $this->actingAs($this->carl)->get($url)->assertInertia(fn (Page $page) => $page->where('timeline.items.0.body', 'Überraschung planen'));
        $this->get($this->url($this->family, "medien/{$media->id}/original"))->assertOk();
        $this->get($this->url($this->family, 'chats'))->assertInertia(fn (Page $page) => $page->where('conversations.0.unread', 1));

        // Auch die Verwaltung der Familie sieht nichts davon.
        $this->actingAs($this->admin);
        $this->get($url)->assertNotFound();
        $this->getJson("{$url}/neu?after=0")->assertNotFound();
        $this->getJson("{$url}/aeltere?before=99")->assertNotFound();
        $this->postJson($url, ['body' => 'x'])->assertNotFound();
        $this->postJson("{$url}/gelesen", ['id' => 1])->assertNotFound();
        $this->get($this->url($this->family, "medien/{$media->id}/original"))->assertNotFound();
        $this->get($this->url($this->family, 'chats'))->assertInertia(fn (Page $page) => $page->has('conversations', 0));
        $this->get($this->url($this->family, 'feed'))->assertInertia(fn (Page $page) => $page->has('timeline.items', 0));

        Notification::assertSentTo($this->carl, PrivateMessageReceived::class,
            fn (PrivateMessageReceived $push) => ! str_contains(json_encode($push->toWebPush()->toArray()), 'planen'));
        Notification::assertNotSentTo($this->admin, PrivateMessageReceived::class);
    }

    public function test_private_chats_have_no_like_route(): void
    {
        $likes = collect(Route::getRoutes()->getRoutes())->map->uri()->filter(fn ($uri) => str_contains($uri, 'like'))->unique()->values();
        $this->assertSame(['familie/{family}/feed/{feedMessage}/like'], $likes->all());
    }

    public function test_writing_stops_when_the_other_person_leaves(): void
    {
        $chat = $this->chat($this->family, $this->ben, $this->carl);
        $this->carl->memberships()->delete();
        $url = $this->url($this->family, "chats/{$chat->id}");

        $this->actingAs($this->ben)->get($url)->assertInertia(fn (Page $page) => $page->where('conversation.can_send', false));
        $this->postJson($url, ['body' => 'noch da?'])->assertForbidden();
        $this->actingAs($this->carl)->get($url)->assertNotFound();
    }

    public function test_own_private_messages_can_be_edited_and_deleted(): void
    {
        $chat = $this->chat($this->family, $this->ben, $this->carl);
        $url = $this->url($this->family, "chats/{$chat->id}");
        $id = $this->actingAs($this->ben)->postJson($url, ['body' => 'Hoppla', 'photos' => [UploadedFile::fake()->image('a.jpg', 40, 40)]])->json('id');

        // Weder die andere Person noch die Verwaltung.
        $this->actingAs($this->carl)->putJson("{$url}/{$id}", ['body' => 'x'])->assertForbidden();
        $this->deleteJson("{$url}/{$id}")->assertForbidden();
        $this->actingAs($this->admin)->putJson("{$url}/{$id}", ['body' => 'x'])->assertNotFound();
        $this->deleteJson("{$url}/{$id}")->assertNotFound();
        // Richtige Nachricht, falscher Chat
        $other = $this->chat($this->family, $this->ben, $this->admin);
        $this->actingAs($this->ben)->deleteJson($this->url($this->family, "chats/{$other->id}/{$id}"))->assertNotFound();

        $this->putJson("{$url}/{$id}", ['body' => 'Richtig'])->assertOk()->assertJsonPath('body', 'Richtig')->assertJsonMissingPath('likes');
        $this->actingAs($this->carl)->getJson("{$url}/neu?after={$id}")->assertJsonPath('recent.0.body', 'Richtig');

        $this->actingAs($this->ben)->deleteJson("{$url}/{$id}")->assertOk();
        $this->assertDatabaseCount('private_messages', 0);
        $this->assertSame([], Storage::disk('media')->allFiles());
        $this->actingAs($this->carl)->getJson("{$url}/neu?after={$id}")->assertJsonPath('recent', []);
        $this->get($this->url($this->family, 'chats'))->assertInertia(fn (Page $page) => $page->has('conversations', 0));
    }

    public function test_after_the_other_person_left_own_messages_can_only_be_deleted(): void
    {
        $chat = $this->chat($this->family, $this->ben, $this->carl);
        $message = $chat->messages()->create(['user_id' => $this->ben->id, 'body' => 'x']);
        $this->carl->memberships()->delete();
        $url = $this->url($this->family, "chats/{$chat->id}/{$message->id}");

        $this->actingAs($this->ben)->putJson($url, ['body' => 'y'])->assertForbidden();
        $this->deleteJson($url)->assertOk();
    }
}
