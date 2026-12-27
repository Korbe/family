<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /** Führt in den Feed der zuletzt benutzten Familie, sofern die Mitgliedschaft noch besteht. */
    public function __invoke(Request $request): RedirectResponse
    {
        if (is_string($token = $request->session()->pull('invitation_token'))) {
            return redirect()->route('invitations.show', $token);
        }

        $family = $request->user()->landingMembership()?->family;

        return $family
            ? redirect()->route('family.feed', $family)
            : redirect()->route('families.create');
    }
}
