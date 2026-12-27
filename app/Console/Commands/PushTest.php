<?php

namespace App\Console\Commands;

use App\Models\User;
use Base64Url\Base64Url;
use Illuminate\Console\Command;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class PushTest extends Command
{
    protected $signature = 'family:push-test {email : E-Mail-Adresse des Kontos}';

    protected $description = 'Schickt eine Test-Nachricht an alle Geräte eines Kontos, ohne Umweg über die Queue';

    public function handle(): int
    {
        $waiting = DB::table('jobs')->where('created_at', '<', now()->subMinute()->getTimestamp())->count();
        $this->line("Aufträge, die länger als eine Minute warten: {$waiting}");
        if ($waiting > 0) {
            $this->warn('Der Queue-Worker läuft vermutlich nicht.');
        }

        if (! config('webpush.vapid.public_key') || ! config('webpush.vapid.private_key')) {
            $this->error('Die VAPID-Schlüssel fehlen. Erst "php artisan webpush:vapid", dann "php artisan optimize".');

            return self::FAILURE;
        }

        // Mit zwischengespeicherter Konfiguration hängt "webpush:vapid" den neuen Schlüssel vor den alten.
        if (strlen(Base64Url::decode(config('webpush.vapid.public_key'))) !== 65 || strlen(Base64Url::decode(config('webpush.vapid.private_key'))) !== 32) {
            $this->error('Die VAPID-Schlüssel sind ungültig. Leere beide Werte in der .env und erzeuge sie neu, siehe docs/BETRIEB.md.');

            return self::FAILURE;
        }

        if (Str::contains((string) config('webpush.vapid.subject'), ['example.com', 'localhost']) || ! config('webpush.vapid.subject')) {
            $this->warn('VAPID_SUBJECT ist noch keine echte Adresse. Manche Dienste lehnen das ab.');
        }

        $user = User::query()->where('email', $this->argument('email'))->first();
        if ($user === null) {
            $this->error('Dieses Konto gibt es nicht.');

            return self::FAILURE;
        }

        foreach ($user->memberships()->get() as $membership) {
            $this->line(sprintf('Eingeschaltet in Familie %d: Feed %s, privat %s, Erinnerungen %s', $membership->family_id, ...array_map(
                fn (bool $on) => $on ? 'ja' : 'nein',
                [$membership->push_feed, $membership->push_private, $membership->push_reminders],
            )));
        }

        if ($user->pushSubscriptions()->doesntExist()) {
            $this->error('Für dieses Konto ist kein Gerät angemeldet. Push muss am Gerät unter "Mein Konto" eingeschaltet werden.');

            return self::FAILURE;
        }

        $reports = app(WebPushChannel::class)->send($user, new class extends Notification
        {
            public function toWebPush(): WebPushMessage
            {
                return (new WebPushMessage)->title('Family Sync')->body('Test: Push funktioniert.')
                    ->icon('/icons/icon-192.png')->tag('test')->data(['url' => '/'])->options(['TTL' => 300, 'urgency' => 'high']);
            }
        });

        foreach ($reports as $report) {
            $this->report($report);
        }

        return collect($reports)->every->isSuccess() ? self::SUCCESS : self::FAILURE;
    }

    private function report(MessageSentReport $report): void
    {
        $service = $report->getRequest()->getUri()->getHost();
        $response = $report->getResponse();

        if ($report->isSuccess()) {
            $this->info("{$service}: angenommen");

            return;
        }

        $this->error("{$service}: abgelehnt, ".($response
            ? 'Status '.$response->getStatusCode().' '.Str::limit((string) $response->getBody(), 200)
            : 'keine Verbindung'));
    }
}
