<?php

namespace Tests;

use App\Models\Family;
use App\Models\PrivateConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('media');
        config(['webpush.vapid.public_key' => null]);
    }

    protected function fakePush(): void
    {
        config(['webpush.vapid.public_key' => 'test']);
        Notification::fake();
    }

    /** Endung wie "feed" oder "chats/3" */
    protected function url(Family $family, string $path): string
    {
        return "/familie/{$family->ulid}/{$path}";
    }

    protected function chat(Family $family, User $a, User $b): PrivateConversation
    {
        $chat = $family->conversations()->create(['direct_key' => PrivateConversation::directKey($a->id, $b->id), 'last_message_at' => now()]);
        $chat->participants()->attach([$a->id, $b->id]);

        return $chat;
    }
}
