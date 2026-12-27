<?php

namespace App\Notifications;

/** Geht nur an die Verwaltung. */
class WichtelComplete extends FamilyPush
{
    protected function preference(): string
    {
        return 'push_reminders';
    }

    protected function body(): string
    {
        return 'Alle haben ihren Wichtelwunsch eingetragen. Du kannst jetzt auslosen.';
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
