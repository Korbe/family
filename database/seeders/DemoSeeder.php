<?php

namespace Database\Seeders;

use App\Models\Family;
use App\Models\User;
use App\Support\ColorPalette;
use Illuminate\Database\Seeder;
use RuntimeException;

/** Beispieldaten nur für Entwicklung. Alle Konten haben das Passwort "test-passwort". */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Beispieldaten dürfen nur lokal angelegt werden.');
        }

        $people = collect([
            ['Anna', 'himbeere', '1988-04-12'], ['Ben', 'see', '1985-11-02'], ['Clara', 'zitrone', '2012-06-21'],
            ['Doris', 'flieder', '1957-09-30'], ['Emil', 'wald', now()->addDays(7)->subYears(34)->format('Y-m-d')],
        ])->map(function (array $row) {
            [$name, $preset, $birthDate] = $row;
            $user = User::factory()->create([
                'first_name' => $name, 'last_name' => 'Beispiel', 'email' => strtolower($name).'@example.test',
            ]);
            $user->profile()->update(['birth_date' => $birthDate]);
            $user->palette()->update(['preset' => $preset, ...ColorPalette::derive(ColorPalette::PRESETS[$preset]['color'])]);

            return $user;
        });
        [$anna, $ben, $clara, $doris, $emil] = $people;

        $home = Family::factory()->withMembers($anna, $ben, $clara, $doris, $emil)->create(['name' => 'Familie Beispiel']);
        $second = Family::factory()->withMembers($ben, $anna)->create(['name' => 'Schwiegerfamilie']);

        $minutes = 300;
        foreach ([
            [$doris, 'Wer kommt am Sonntag zum Essen?'], [$ben, 'Wir sind zu dritt dabei.'], [$ben, 'Sollen wir etwas mitbringen?'],
            [$clara, 'Ich will Kaiserschmarrn!'], [$anna, 'Dann bringe ich Zwetschkenröster mit.'], [$doris, 'Perfekt, um 12 geht es los.'],
        ] as [$author, $text]) {
            $message = $home->feedMessages()->make(['user_id' => $author->id, 'body' => $text]);
            $message->created_at = now()->subMinutes($minutes -= 20);
            $message->save();
        }
        $second->feedMessages()->create(['user_id' => $ben->id, 'body' => 'Willkommen in der zweiten Familie.']);

        $home->events()->create([
            'created_by' => $doris->id, 'title' => 'Sonntagsessen', 'location' => 'Bei Doris',
            'starts_at' => now()->next('Sunday')->setTime(11, 0), 'ends_at' => now()->next('Sunday')->setTime(14, 0),
        ]);
    }
}
