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

    /** Name, Rollen, Einladungen, Mitglieder entfernen, Familie löschen. */
    public function manage(User $user, Family $family): bool
    {
        return $user->membershipIn($family->id)?->role === FamilyRole::Admin;
    }
}
