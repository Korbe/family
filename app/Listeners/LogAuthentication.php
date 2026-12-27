<?php

namespace App\Listeners;

use App\Support\SecurityLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Events\Dispatcher;

class LogAuthentication
{
    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return array_fill_keys(
            [Login::class, Logout::class, Failed::class, Lockout::class, PasswordReset::class, Registered::class],
            'handle',
        );
    }

    public function handle(object $event): void
    {
        SecurityLog::write('auth.'.strtolower(class_basename($event)), [
            'user' => isset($event->user) ? $event->user->getAuthIdentifier() : null,
        ]);
    }
}
