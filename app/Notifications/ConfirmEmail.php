<?php

namespace App\Notifications;

use App\Models\User;
use App\Support\PersonalMail;
use App\Support\Present;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** In der Queue, damit ein Problem beim Mailversand die Registrierung nicht scheitern lässt. */
class ConfirmEmail extends Notification implements ShouldQueue
{
    use Queueable;

    private const DAYS = 7;

    /** @return array<int, string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(User $user): MailMessage
    {
        $path = URL::temporarySignedRoute('email.confirm', now()->addDays(self::DAYS), [
            'user' => $user->id, 'hash' => sha1($user->email),
        ], absolute: false);

        return PersonalMail::make(
            subject: 'Bestätige deine E-Mail-Adresse für Family Sync',
            colors: Present::palette($user),
            name: $user->name,
            bubble: 'Ja, das ist meine Adresse!',
            action: 'E-Mail bestätigen',
            url: url($path),
            notes: ['Nur mit einer richtigen Adresse kannst du dein Passwort zurücksetzen.', 'Der Link gilt '.self::DAYS.' Tage. Falls du das nicht warst, musst du nichts tun.'],
        );
    }
}
