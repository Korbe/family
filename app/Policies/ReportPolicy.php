<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_super_admin;
    }

    public function update(User $user, Report $report): bool
    {
        return $user->is_super_admin;
    }

    public function delete(User $user, Report $report): bool
    {
        return $user->is_super_admin;
    }
}
