<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\FamilyInvitation;
use App\Notifications\InvitedToFamily;
use App\Services\FamilyMembers;
use App\Support\CurrentFamily;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

class InvitationController extends Controller
{
    public function __construct(private readonly FamilyMembers $members) {}

    public function show(Request $request, string $token): Response
    {
        $invitation = FamilyInvitation::findOpenByToken($token);

        if ($invitation && ! $request->user()) {
            $request->session()->put('invitation_token', $token);
        }

        return Inertia::render('Invitation', [
            'token' => $token,
            'family_name' => $invitation?->family->name,
            'already_member' => $invitation && $request->user()?->membershipIn($invitation->family_id) !== null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $family = $this->members->accept($token, $request->user());
        $request->session()->forget('invitation_token');

        return $family
            ? redirect()->route('family.feed', $family)
            : redirect()->route('invitations.show', $token);
    }

    public function store(Request $request, CurrentFamily $current): RedirectResponse
    {
        Gate::authorize('invite', $current->family);
        $data = $request->validate([
            'email' => ['nullable', 'email', 'max:255', 'prohibited_if_accepted:shared'],
            'shared' => ['boolean'],
        ]);

        [, $token] = $this->members->invite($current->family, $request->user(), $data['email'] ?? null, $request->boolean('shared'));
        $link = route('invitations.show', $token);

        if (! empty($data['email'])) {
            Notification::route('mail', $data['email'])
                ->notify(new InvitedToFamily($current->family->name, $request->user()->name, $link, Present::palette($request->user())));
        }

        return back()->with('invite_link', $link)
            ->with('status', empty($data['email']) ? 'Einladungslink erstellt.' : 'Einladung verschickt.');
    }

    public function destroy(CurrentFamily $current, Family $family, int $invitation): RedirectResponse
    {
        Gate::authorize('invite', $current->family);
        $current->family->invitations()->findOrFail($invitation)->delete();

        return back()->with('status', 'Einladung zurückgezogen.');
    }
}
