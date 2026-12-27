<?php

namespace App\Notifications;

use App\Models\Family;

class BirthdayReminder extends FamilyPush
{
    public function __construct(Family $family, public readonly string $text)
    {
        parent::__construct($family);
    }

    protected function preference(): string
    {
        return 'push_reminders';
    }

    protected function body(): string
    {
        return $this->text;
    }

    protected function url(): string
    {
        return route('family.feed', $this->family, false);
    }

    protected function tag(): string
    {
        return 'birthday';
    }
}
