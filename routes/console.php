<?php

use App\Services\OneTimeMedia;
use App\Services\SystemBot;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;

Artisan::command('family:birthday-reminders', function (SystemBot $bot) {
    $this->info($bot->remindOfBirthdays().' Geburtstags-Hinweise angelegt.');
})->purpose('Legt persönliche Geburtstags-Hinweise sieben Tage vorher an');

Artisan::command('family:cleanup', function () {
    // Bleibt nur nach einem harten Abbruch während eines Uploads liegen.
    $directory = storage_path('app/private/tmp');
    $files = is_dir($directory) ? File::files($directory) : [];

    foreach ($files as $file) {
        if ($file->getMTime() < now()->subDay()->getTimestamp()) {
            File::delete($file->getPathname());
        }
    }
})->purpose('Entfernt liegengebliebene Upload-Zwischendateien');

Artisan::command('family:purge-viewed', function (OneTimeMedia $once) {
    $this->info($once->purgeFinished().' Nachrichten geleert.');
})->purpose('Löscht angesehene und abgelaufene Fotos und Videos zum einmal Ansehen');

Schedule::command('family:birthday-reminders')
    ->dailyAt(config('family.reminder_time'))
    ->timezone(config('family.timezone'))
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command('family:purge-viewed')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('family:cleanup')->daily();
Schedule::command('auth:clear-resets')->daily();
Schedule::command('queue:prune-failed --hours=336')->daily();
