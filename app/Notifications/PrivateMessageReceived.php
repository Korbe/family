<?php

namespace App\Notifications;

use App\Models\Family;
use App\Models\PrivateConversation;

/** Nennt bewusst keinen Inhalt, damit am Sperrbildschirm nichts Privates steht. */
class PrivateMessageReceived extends FamilyPush
{
    public function __construct(
        public readonly PrivateConversation $conversation,
        Family $family,
        public readonly string $sender,
    ) {
        parent::__construct($family);
    }

    protected function preference(): string
    {
        return 'push_private';
    }

    protected function body(): string
    {
        return $this->sender.' hat dir privat geschrieben.';
    }

    protected function url(): string
    {
        return route('family.chats.show', [$this->family, $this->conversation], false);
    }

    protected function tag(): string
    {
        return 'chat-'.$this->conversation->id;
    }
}
