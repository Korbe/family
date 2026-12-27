<?php

namespace App\Notifications;

use App\Support\PersonalMail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Verschlüsselt in der Queue, weil der Link den Einladungs-Token enthält. */
class InvitedToFamily extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    /** @param  array{bubble: string, text: string, accent: string}  $colors  Farben der einladenden Person */
    public function __construct(
        private readonly string $familyName,
        private readonly string $inviterName,
        private readonly string $link,
        private readonly array $colors,
    ) {}

    /** @return array<int, string> */
    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return PersonalMail::make(
            subject: "{$this->inviterName} lädt dich zu „{$this->familyName}“ ein",
            colors: $this->colors,
            name: $this->inviterName,
            bubble: "Mach mit bei „{$this->familyName}“!",
            action: 'Einladung ansehen',
            url: $this->link,
            notes: ['In der Family Sync schreibt ihr miteinander, teilt Fotos und plant Termine.', 'Der Link gilt '.config('family.invitation_days').' Tage und nur für dich.'],
        );
    }
}
