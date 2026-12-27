<?php

namespace App\Notifications;

use App\Models\Family;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Basis aller Push-Nachrichten. Die Mitgliedschaft wird beim tatsächlichen Versand
 * noch einmal geprüft, weil zwischen Auslösen und Versand jemand austreten kann.
 */
abstract class FamilyPush extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public bool $deleteWhenMissingModels = true;

    // Nicht readonly: Die Queue stellt die Eigenschaft aus der Kindklasse heraus wieder her.
    public function __construct(public Family $family)
    {
        $this->afterCommit();
    }

    /** Name der Einstellung in family_memberships */
    abstract protected function preference(): string;

    abstract protected function body(): string;

    abstract protected function url(): string;

    /** Gleiche Tags ersetzen sich am Gerät, statt sich zu stapeln. */
    abstract protected function tag(): string;

    /** @return array<int, class-string> */
    public function via(): array
    {
        return config('webpush.vapid.public_key') ? [WebPushChannel::class] : [];
    }

    public function shouldSend(User $notifiable): bool
    {
        return (bool) $notifiable->membershipIn($this->family->id)?->{$this->preference()};
    }

    public function toWebPush(): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->family->name)
            ->body($this->body())
            ->icon('/icons/icon-192.png')
            ->badge('/icons/badge-96.png')
            ->tag($this->tag())
            ->data(['url' => $this->url()])
            ->options(['TTL' => 86400, 'urgency' => 'high']);
    }
}
