<?php

namespace App\Policies;

use App\Enums\FamilyRole;
use App\Models\CalendarEvent;
use App\Models\User;

class CalendarEventPolicy
{
    /** Eigene Einträge und, für die Verwaltung, alle Einträge der Familie. */
    public function update(User $user, CalendarEvent $event): bool
    {
        $membership = $user->membershipIn($event->family_id);

        return $membership !== null
            && ($event->created_by === $user->id || $membership->role === FamilyRole::Admin);
    }

    public function delete(User $user, CalendarEvent $event): bool
    {
        return $this->update($user, $event);
    }
}
