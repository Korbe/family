<?php

namespace App\Policies;

use App\Enums\FamilyRole;
use App\Models\GalleryPhoto;
use App\Models\User;

class GalleryPhotoPolicy
{
    /** Beschriften: eigene Fotos und, für die Verwaltung, alle Fotos der Familie. */
    public function update(User $user, GalleryPhoto $photo): bool
    {
        $membership = $user->membershipIn($photo->family_id);

        return $membership !== null
            && ($photo->user_id === $user->id || $membership->role === FamilyRole::Admin);
    }

    /** Aufräumen dürfen alle Mitglieder, die Galerie gehört der Familie gemeinsam. */
    public function delete(User $user, GalleryPhoto $photo): bool
    {
        return $user->membershipIn($photo->family_id) !== null;
    }
}
