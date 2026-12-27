<?php

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\Events\NotificationFailed;

/** Laravel findet diesen Listener selbst. Lehnt ein Push-Dienst ab, scheitert der Queue-Job nicht. Ohne diesen Eintrag ginge das spurlos unter. */
class LogRejectedPush
{
    public function handle(NotificationFailed $event): void
    {
        $response = $event->report->getResponse();

        // Die volle Adresse des Geräts gehört nicht ins Protokoll, wer sie kennt, kann dorthin senden.
        Log::warning('push.rejected', [
            'user' => $event->subscription->subscribable_id,
            'service' => $event->report->getRequest()->getUri()->getHost(),
            'status' => $response?->getStatusCode(),
            'answer' => $response ? Str::limit((string) $response->getBody(), 200) : 'keine Verbindung',
        ]);
    }
}
