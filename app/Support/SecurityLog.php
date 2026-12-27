<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

final class SecurityLog
{
    /**
     * Protokolliert nur IDs und die IP-Adresse, keine Namen, E-Mails oder Inhalte.
     *
     * @param  array<string, int|string|null>  $context
     */
    public static function write(string $event, array $context = []): void
    {
        Log::channel('security')->info($event, $context + ['ip' => request()->ip()]);
    }
}
