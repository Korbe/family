<?php

namespace App\Http\Middleware;

use App\Enums\ReportStatus;
use App\Models\Family;
use App\Models\Report;
use App\Models\User;
use App\Services\ChatOverview;
use App\Support\CurrentFamily;
use App\Support\PhotoRules;
use App\Support\Present;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;
use Laravel\Fortify\Fortify;

class HandleInertiaRequests extends Middleware
{
    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        // Verschlüsselter Browserverlauf braucht WebCrypto und damit HTTPS.
        Inertia::encryptHistory($request->isSecure());

        return [
            ...parent::share($request),
            'auth' => fn () => ($user = $request->user())
                ? Present::self($user) + [
                    'can_create_families' => $user->can('create', Family::class),
                    // Neue Meldungen, null für alle außer dem Super-Admin.
                    'new_reports' => $user->can('viewAny', Report::class)
                        ? Report::query()->where('status', ReportStatus::Open)->count()
                        : null,
                ]
                : null,
            'families' => fn () => $request->user()?->families()->orderBy('name')->get()
                ->map(fn (Family $family) => ['id' => $family->ulid, 'name' => $family->name]) ?? [],
            'family' => fn () => ($current = $this->currentFamily($request)) ? $this->family($current, $request->user()) : null,
            'flash' => fn () => [
                // Fortify meldet nur Kennungen statt lesbarer Texte.
                'status' => match ($status = $request->session()->get('status')) {
                    Fortify::PROFILE_INFORMATION_UPDATED => 'Dein Profil ist gespeichert.',
                    Fortify::PASSWORD_UPDATED => 'Dein Passwort ist geändert.',
                    default => $status,
                },
                'invite_link' => $request->session()->get('invite_link'),
            ],
            'video_mb' => PhotoRules::videoMegabytes(),
            'push_key' => config('webpush.vapid.public_key') ?: null,
        ];
    }

    /** Außerhalb des Familienbereichs (z. B. Konto) zeigt die Navigation die zuletzt benutzte Familie. */
    private function currentFamily(Request $request): ?CurrentFamily
    {
        if ($current = $request->attributes->get(CurrentFamily::class)) {
            return $current;
        }

        $user = $request->user();
        $membership = $user?->hasCompletedOnboarding() ? $user->landingMembership() : null;

        return $membership ? new CurrentFamily($membership->family, $membership) : null;
    }

    /** @return array<string, mixed> */
    private function family(CurrentFamily $current, User $user): array
    {
        return [
            'id' => $current->family->ulid,
            'name' => $current->family->name,
            'is_admin' => $current->isAdmin(),
            'can_invite' => $user->can('invite', $current->family),
            // Farbband in der Kopfzeile: eine Farbe je Mitglied.
            'colors' => $current->family->members()->with('palette')->orderByPivot('created_at')->get()
                ->map(fn (User $member) => Present::palette($member)['bubble']),
            'unread' => app(ChatOverview::class)->unreadCounts($current, $user),
        ];
    }
}
