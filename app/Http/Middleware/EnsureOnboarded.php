<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboarded
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->hasCompletedOnboarding()) {
            return $next($request);
        }

        abort_if($request->expectsJson(), 409, 'Bitte schließe zuerst die Einrichtung ab.');

        return redirect()->route('onboarding.show');
    }
}
