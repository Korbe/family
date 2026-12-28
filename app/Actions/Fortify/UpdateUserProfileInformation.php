<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\ProfileRules;
use App\Support\SecurityLog;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /** @param  array<string, mixed>  $input */
    public function update(User $user, array $input): void
    {
        $input['email'] = Str::lower((string) ($input['email'] ?? ''));
        $emailChanges = $input['email'] !== $user->email;

        $data = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            // Die E-Mail-Adresse ist der Schlüssel zum Konto (Passwort zurücksetzen).
            'current_password' => $emailChanges ? ['required', 'current_password:web'] : ['nullable'],
            ...ProfileRules::rules(),
        ])->validate();

        DB::transaction(function () use ($user, $data, $emailChanges) {
            $user->forceFill(Arr::only($data, ['first_name', 'last_name', 'email'])
                + ($emailChanges ? ['email_verified_at' => null] : []))->save();
            $user->profile()->updateOrCreate([], Arr::only($data, array_keys(ProfileRules::rules())));
        });

        if ($emailChanges) {
            $user->sendEmailVerificationNotification();
            SecurityLog::write('user.email_changed', ['user' => $user->id]);
        }
    }
}
