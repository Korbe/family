<?php

namespace App\Policies;

use App\Enums\FamilyRole;
use App\Models\GalleryAlbum;
use App\Models\User;

class GalleryAlbumPolicy
{
    /** Umbenennen und löschen. Anlegen und befüllen dürfen alle Mitglieder. */
    public function update(User $user, GalleryAlbum $album): bool
    {
        $membership = $user->membershipIn($album->family_id);

        return $membership !== null
            && ($album->created_by === $user->id || $membership->role === FamilyRole::Admin);
    }

    public function delete(User $user, GalleryAlbum $album): bool
    {
        return $this->update($user, $album);
    }
}
