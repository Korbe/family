<?php

namespace App\Notifications;

class WichtelStarted extends FamilyPush
{
    protected function preference(): string
    {
        return 'push_reminders';
    }

    protected function body(): string
    {
        return 'Das Wichteln ist gestartet! Trag deinen Wunsch ein.';
    }

    protected function url(): string
    {
        return route('family.wichteln', $this->family, false);
    }

    protected function tag(): string
    {
        return 'wichtel-'.$this->family->ulid;
    }
}
