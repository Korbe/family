<?php

namespace App\Services;

use App\Models\Family;
use App\Models\PrivateConversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PrivateChats
{
    /** Öffnet den Chat zweier Mitglieder dieser Familie oder legt ihn an. Die Mitgliedschaft prüft der Aufrufer. */
    public function open(Family $family, User $user, User $other): PrivateConversation
    {
        return DB::transaction(function () use ($family, $user, $other) {
            $conversation = $family->conversations()
                ->createOrFirst(['direct_key' => PrivateConversation::directKey($user->id, $other->id)]);
            $conversation->participants()->syncWithoutDetaching([$user->id, $other->id]);

            return $conversation;
        });
    }
}
