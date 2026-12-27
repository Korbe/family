<?php

namespace App\Policies;

use App\Models\FamilyMembership;
use App\Models\PrivateConversation;
use App\Models\User;

class PrivateConversationPolicy
{
    /** Auch die Familienverwaltung hat keinen Zugriff auf fremde Privatchats. */
    public function view(User $user, PrivateConversation $conversation): bool
    {
        return $user->membershipIn($conversation->family_id) !== null
            && $conversation->participants()->whereKey($user->id)->exists();
    }

    /** Schreiben geht nur, solange beide Personen noch in dieser Familie sind. */
    public function send(User $user, PrivateConversation $conversation): bool
    {
        if (! $this->view($user, $conversation)) {
            return false;
        }

        return FamilyMembership::query()
            ->where('family_id', $conversation->family_id)
            ->whereIn('user_id', $conversation->participants()->select('users.id'))
            ->count() === 2;
    }
}
