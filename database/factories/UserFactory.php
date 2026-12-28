<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\ColorPalette;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    private static ?string $password = null;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= bcrypt('test-passwort'),
            'last_family_id' => null,
            'remember_token' => null,
            'is_super_admin' => false,
            'onboarding_completed_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            if ($user->onboarding_completed_at === null) {
                return;
            }

            $user->profile()->create(['birth_date' => fake()->dateTimeBetween('-80 years', '-5 years')->format('Y-m-d')]);
            $preset = fake()->randomElement(array_keys(ColorPalette::PRESETS));
            $user->palette()->create([
                'source' => 'preset', 'preset' => $preset, ...ColorPalette::derive(ColorPalette::PRESETS[$preset]['color']),
            ]);
        });
    }

    /** Frisch registriert: noch kein Passwort, kein Profil. */
    public function registered(): static
    {
        return $this->state(['password' => null, 'email_verified_at' => null, 'onboarding_completed_at' => null]);
    }
}
