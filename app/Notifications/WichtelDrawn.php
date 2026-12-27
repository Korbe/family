<?php

namespace App\Notifications;

/** Verrät bewusst nicht, wer gezogen wurde: Der Text steht auch auf dem Sperrbildschirm. */
class WichtelDrawn extends FamilyPush
{
    protected function preference(): string
    {
        return 'push_reminders';
    }

    protected function body(): string
    {
        return 'Die Wichtel sind ausgelost! Schau nach, wen du beschenkst.';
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
