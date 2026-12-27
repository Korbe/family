<?php

namespace Database\Factories;

use App\Enums\FamilyRole;
use App\Models\Family;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Family> */
class FamilyFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name' => 'Familie '.fake()->unique()->lastName()];
    }

    /** Die erste Person verwaltet die Familie. */
    public function withMembers(User ...$users): static
    {
        return $this->afterCreating(function (Family $family) use ($users) {
            foreach ($users as $index => $user) {
                $family->memberships()->create([
                    'user_id' => $user->id,
                    'role' => $index === 0 ? FamilyRole::Admin : FamilyRole::Member,
                ]);
            }
        });
    }
}
