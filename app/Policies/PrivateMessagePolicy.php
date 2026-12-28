<?php

namespace App\Policies;

use App\Models\PrivateMessage;
use App\Models\User;

class PrivateMessagePolicy
{
    /** Ändern ist wie Schreiben: nur solange beide noch in der Familie sind. */
    public function update(User $user, PrivateMessage $message): bool
    {
        return $message->user_id === $user->id && $user->can('send', $message->conversation);
    }

    public function delete(User $user, PrivateMessage $message): bool
    {
        return $message->user_id === $user->id && $user->can('view', $message->conversation);
    }
}
