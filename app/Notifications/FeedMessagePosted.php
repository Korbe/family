<?php

namespace App\Notifications;

use App\Models\Family;
use App\Models\FeedMessage;
use Illuminate\Support\Str;

class FeedMessagePosted extends FamilyPush
{
    public function __construct(public readonly FeedMessage $message, Family $family)
    {
        parent::__construct($family);
    }

    protected function preference(): string
    {
        return 'push_feed';
    }

    protected function body(): string
    {
        $author = $this->message->user->first_name;

        return filled($this->message->body)
            ? $author.': '.Str::limit($this->message->body, 120)
            : $author.match (true) {
                $this->message->view_once => ' hat etwas zum einmal Ansehen geteilt.',
                $this->message->mediaLabel() === 'Video' => ' hat ein Video geteilt.',
                default => ' hat ein Foto geteilt.',
            };
    }

    protected function url(): string
    {
        return route('family.feed', $this->family, false);
    }

    protected function tag(): string
    {
        return 'feed-'.$this->family->ulid;
    }
}
