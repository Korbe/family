<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/** Legt den Super-Admin an. Das Startpasswort nach der ersten Anmeldung in der App ändern. */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        // Läuft bei jedem Deployment mit: Geändertes Passwort und geänderte E-Mail bleiben.
        if (User::query()->where('is_super_admin', true)->exists()) {
            return;
        }

        User::query()->firstOrCreate(
            ['email' => 'korbitschl@gmail.com'],
            ['first_name' => 'Lukas', 'last_name' => 'Korbitsch', 'password' => 'password'],
        )->forceFill(['is_super_admin' => true])->save();
    }
}
