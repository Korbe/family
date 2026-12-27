<?php

namespace App\Actions\Fortify;

use App\Models\FamilyInvitation;
use App\Models\User;
use App\Services\FamilyMembers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Legt das Konto noch ohne Passwort an. Das Passwort ist Schritt 1 des Onboardings.
 */
class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly FamilyMembers $members) {}

    /** @param  array<string, mixed>  $input */
    public function create(array $input): User
    {
        $key = 'register:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['email' => 'Zu viele Versuche. Bitte warte ein paar Minuten.']);
        }
        RateLimiter::hit($key, 600);

        $token = session('invitation_token');
        $invited = is_string($token) && FamilyInvitation::findOpenByToken($token) !== null;

        if (! $invited && ! config('family.open_registration')) {
            throw ValidationException::withMessages(['email' => 'Für ein neues Konto brauchst du einen Einladungslink.']);
        }

        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
        ])->validate();

        return DB::transaction(function () use ($data, $invited, $token) {
            $user = User::create($data);

            if ($invited && $this->members->accept($token, $user)) {
                session()->forget('invitation_token');
            }

            return $user;
        });
    }
}
