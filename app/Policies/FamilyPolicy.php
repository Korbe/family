<?php

namespace App\Policies;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\User;

class FamilyPolicy
{
    public function view(User $user, Family $family): bool
    {
        return $user->membershipIn($family->id) !== null;
    }

    /** Nur Gründen. In fremde Familien schaut auch der Super-Admin nicht. */
    public function create(User $user): bool
    {
        return $user->is_super_admin;
    }

    /** Einladen darf nur der Super-Admin, und nur in Familien, in denen er selbst Mitglied ist. */
    public function invite(User $user, Family $family): bool
    {
        return $user->is_super_admin && $this->view($user, $family);
    }

    /** Name, Rollen, Mitglieder entfernen, Familie löschen. */
    public function manage(User $user, Family $family): bool
    {
        return $user->membershipIn($family->id)?->role === FamilyRole::Admin;
    }
}
