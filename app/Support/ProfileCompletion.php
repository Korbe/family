<?php

namespace App\Support;

use App\Models\User;

/**
 * Fortschritt des eigenen Profils. Sieht nur die Person selbst, nie die Familie.
 * Alles außer dem Bild fragt schon das Onboarding ab: Wer dort alles ausfüllt, startet bei 80 %.
 */
final class ProfileCompletion
{
    /** @return array{percent: int, steps: array<int, array{key: string, label: string, done: bool}>} */
    public static function for(User $user): array
    {
        $profile = $user->profile;
        $steps = [
            ['birthday', 'Geburtstag eintragen', $profile?->birth_date !== null],
            ['color', 'Farbe auswählen', $user->palette !== null],
            ['phone', 'Telefonnummer eintragen', filled($profile?->phone)],
            // In kleinen Orten gibt es nur eine Hausnummer und keine Straße.
            ['address', 'Adresse eintragen', (filled($profile?->street) || filled($profile?->house_number))
                && filled($profile?->postal_code) && filled($profile?->city)],
            ['avatar', 'Profilbild hinzufügen', $user->hasMedia('avatar')],
        ];
        $done = count(array_filter(array_column($steps, 2)));

        return [
            'percent' => (int) round($done / count($steps) * 100),
            'steps' => array_map(fn (array $step) => ['key' => $step[0], 'label' => $step[1], 'done' => $step[2]], $steps),
        ];
    }
}
