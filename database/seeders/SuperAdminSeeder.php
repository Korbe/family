<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Password;

/**
 * Legt das Konto an, das Familien gründen darf. Beliebig oft ausführbar, auch in Produktion.
 * Lokal ist das Passwort "password". Überall sonst wäre das für alle erratbar,
 * dort erscheint stattdessen ein Link zum Setzen. Ein gesetztes Passwort bleibt immer erhalten.
 */
class SuperAdminSeeder extends Seeder
{
    public const EMAIL = 'korbitschl@gmail.com';

    private const LOCAL_PASSWORD = 'password';

    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['email' => self::EMAIL],
            ['first_name' => 'Lukas', 'last_name' => 'Korbitsch'],
        )->refresh();
        $user->forceFill(['is_super_admin' => true])->save();

        if ($user->password !== null) {
            $this->command?->info('Super-Admin ist eingerichtet: '.self::EMAIL);

            return;
        }

        if (app()->environment('local')) {
            $user->forceFill(['password' => self::LOCAL_PASSWORD])->save();
            $this->command?->info('Super-Admin angelegt: '.self::EMAIL.', Passwort "'.self::LOCAL_PASSWORD.'"');

            return;
        }

        $link = route('password.reset', ['token' => Password::createToken($user), 'email' => $user->email]);
        $this->command?->info('Super-Admin angelegt. Passwort setzen (Link gilt '.config('auth.passwords.users.expire').' Minuten):');
        $this->command?->line($link);
    }
}
