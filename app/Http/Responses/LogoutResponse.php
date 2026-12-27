<?php

namespace App\Http\Responses;

use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LogoutResponse implements LogoutResponseContract
{
    public function toResponse($request): Response
    {
        // Entfernt Verlaufsdaten und zwischengespeicherte Bilder von geteilten Geräten.
        Inertia::clearHistory();

        return redirect()->route('login')->header('Clear-Site-Data', '"cache"');
    }
}
