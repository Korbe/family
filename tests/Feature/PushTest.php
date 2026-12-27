<?php

namespace Tests\Feature;

use App\Models\User;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\Events\NotificationFailed;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private function report(int $status): MessageSentReport
    {
        return new MessageSentReport(new Request('POST', 'https://web.push.apple.com/geheim'), new Response($status, [], '{"reason":"BadJwtToken"}'), $status < 300);
    }

    public function test_rejected_push_is_logged_without_the_device_address(): void
    {
        $user = User::factory()->create();
        $subscription = $user->updatePushSubscription('https://web.push.apple.com/geheim', 'k', 'a');
        Log::spy();
        event(new NotificationFailed($this->report(403), $subscription, new WebPushMessage));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $message === 'push.rejected'
            && $context['status'] === 403 && $context['service'] === 'web.push.apple.com'
            && ! str_contains(json_encode($context), 'geheim'));
    }

    public function test_command_names_the_problem(): void
    {
        $user = User::factory()->create();
        $run = fn () => $this->artisan('family:push-test', ['email' => $user->email]);

        config(['webpush.vapid' => ['subject' => 'mailto:a@b.at', 'public_key' => null, 'private_key' => null]]);
        $run()->expectsOutputToContain('VAPID-Schlüssel fehlen')->assertFailed();
        $public = str_repeat('A', 87);
        $private = str_repeat('A', 43);
        config(['webpush.vapid.public_key' => $public.$public, 'webpush.vapid.private_key' => $private.$private]);
        $run()->expectsOutputToContain('VAPID-Schlüssel sind ungültig')->assertFailed();
        config(['webpush.vapid.public_key' => $public, 'webpush.vapid.private_key' => $private]);
        $run()->expectsOutputToContain('kein Gerät angemeldet')->assertFailed();

        $user->updatePushSubscription('https://web.push.apple.com/geheim', 'k', 'a');
        $this->mock(WebPushChannel::class)->shouldReceive('send')->andReturn([$this->report(403)], [$this->report(201)]);
        $run()->expectsOutputToContain('abgelehnt, Status 403')->assertFailed();
        $run()->expectsOutputToContain('angenommen')->assertSuccessful();
    }
}
