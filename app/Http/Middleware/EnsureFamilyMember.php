<?php

namespace App\Http\Middleware;

use App\Models\Family;
use App\Support\CurrentFamily;
use App\Support\SecurityLog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mandantengrenze: Jede Route unter /familie/{family} läuft hier durch.
 * Fremde Familien antworten wie nicht vorhandene mit 404.
 */
class EnsureFamilyMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $family = $request->route('family');
        $user = $request->user();
        $membership = $family instanceof Family ? $user->membershipIn($family->id) : null;

        if ($membership === null) {
            SecurityLog::write('family.access_denied', [
                'user' => $user->id,
                'family' => $family instanceof Family ? $family->id : null,
            ]);
            abort(404);
        }

        $membership->setRelation('family', $family);
        $request->attributes->set(CurrentFamily::class, new CurrentFamily($family, $membership));

        if ($request->isMethod('GET') && ! $request->expectsJson() && $user->last_family_id !== $family->id) {
            $user->forceFill(['last_family_id' => $family->id])->saveQuietly();
        }

        return $next($request);
    }
}
