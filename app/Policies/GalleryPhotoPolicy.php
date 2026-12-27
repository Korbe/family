<?php

namespace App\Policies;

use App\Enums\FamilyRole;
use App\Models\GalleryPhoto;
use App\Models\User;

class GalleryPhotoPolicy
{
    /** Eigene Einträge und, für die Verwaltung, alle Einträge der Familie. */
    public function update(User $user, GalleryPhoto $photo): bool
    {
        $membership = $user->membershipIn($photo->family_id);

        return $membership !== null
            && ($photo->user_id === $user->id || $membership->role === FamilyRole::Admin);
    }

    public function delete(User $user, GalleryPhoto $photo): bool
    {
        return $this->update($user, $photo);
    }
}
