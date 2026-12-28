<?php

namespace App\Support;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\FamilyMembership;
use Illuminate\Support\Collection;

/**
 * Der geprüfte Familienkontext einer Anfrage. Wird ausschließlich von
 * EnsureFamilyMember erzeugt, nachdem die Mitgliedschaft feststeht.
 */
final class CurrentFamily
{
    private ?Collection $memberIds = null;

    public function __construct(
        public readonly Family $family,
        public readonly FamilyMembership $membership,
    ) {}

    public function isAdmin(): bool
    {
        return $this->membership->role === FamilyRole::Admin;
    }

    public function hasMember(int $userId): bool
    {
        return $this->memberIds()->has($userId);
    }

    public function memberCount(): int
    {
        return $this->memberIds()->count();
    }

    private function memberIds(): Collection
    {
        return $this->memberIds ??= $this->family->memberships()->pluck('user_id')->flip();
    }
}
