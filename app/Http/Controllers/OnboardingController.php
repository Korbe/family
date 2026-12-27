<?php

namespace App\Http\Controllers;

use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Requests\PaletteRequest;
use App\Models\User;
use App\Support\ColorPalette;
use App\Support\ProfileRules;
use App\Support\SecurityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController extends Controller
{
    use PasswordValidationRules;

    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasCompletedOnboarding()) {
            return redirect()->route('home');
        }

        return Inertia::render('Onboarding', [
            'step' => $this->step($request->user()),
            'presets' => ColorPalette::PRESETS,
        ]);
    }

    public function password(Request $request): RedirectResponse
    {
        // Nur solange noch keines gesetzt ist. Danach gilt der normale Weg mit altem Passwort.
        abort_unless($this->step($request->user()) === 1, 409);

        $data = $request->validate(['password' => $this->passwordRules()]);
        $request->user()->forceFill(['password' => $data['password']])->save();
        $request->session()->regenerate();
        SecurityLog::write('user.password_set', ['user' => $request->user()->id]);

        return redirect()->route('onboarding.show');
    }

    public function profile(Request $request): RedirectResponse
    {
        abort_unless($this->step($request->user()) === 2, 409);
        $request->user()->profile()->updateOrCreate([], $request->validate(ProfileRules::rules()));

        return redirect()->route('onboarding.show');
    }

    public function palette(PaletteRequest $request): RedirectResponse
    {
        abort_unless($this->step($request->user()) === 3, 409);
        $request->save();

        return redirect()->route('onboarding.show');
    }

    public function complete(Request $request): RedirectResponse
    {
        abort_unless($this->step($request->user()) === 4, 409);
        $request->user()->forceFill(['onboarding_completed_at' => now()])->save();

        return redirect()->route('home');
    }

    private function step(User $user): int
    {
        return match (true) {
            $user->password === null => 1,
            $user->profile?->birth_date === null => 2,
            $user->palette === null => 3,
            default => 4,
        };
    }
}
