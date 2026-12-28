<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailController extends Controller
{
    /**
     * Braucht keine Anmeldung: Der Link öffnet sich am Handy oft im Browser statt in der App.
     * Er bestätigt nur, dass jemand diese Mail bekommen hat.
     */
    public function confirm(Request $request, int $user, string $hash): RedirectResponse
    {
        $account = $request->hasValidRelativeSignature() ? User::find($user) : null;

        // Nach einer Änderung der Adresse gilt der alte Link nicht mehr.
        if ($account === null || ! hash_equals(sha1($account->email), $hash)) {
            return $this->done($request, 'Dieser Link gilt nicht mehr. Unter „Mein Konto“ bekommst du einen neuen.');
        }

        if (! $account->hasVerifiedEmail()) {
            $account->markEmailAsVerified();
            SecurityLog::write('user.email_confirmed', ['user' => $account->id]);
        }

        return $this->done($request, 'Danke, die E-Mail-Adresse ist bestätigt.');
    }

    public function send(Request $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('status', "Der Link ist unterwegs an {$request->user()->email}.");
    }

    private function done(Request $request, string $status): RedirectResponse
    {
        return redirect()->route($request->user() ? 'account.edit' : 'login')->with('status', $status);
    }
}
