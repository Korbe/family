<?php

namespace App\Policies;

use App\Models\FeedMessage;
use App\Models\User;

class FeedMessagePolicy
{
    public function update(User $user, FeedMessage $message): bool
    {
        return $this->delete($user, $message);
    }

    /** Nur die eigene Nachricht, auch die Verwaltung löscht keine fremden. */
    public function delete(User $user, FeedMessage $message): bool
    {
        return $message->user_id === $user->id && $user->membershipIn($message->family_id) !== null;
    }
}
