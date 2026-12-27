<?php

namespace App\Support;

final class ProfileRules
{
    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        return [
            'birth_date' => ['required', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\/\s.-]+$/'],
            'street' => ['nullable', 'string', 'max:255'],
            'house_number' => ['nullable', 'string', 'max:20'],
            // Auch ausländische Postleitzahlen, etwa "SW1A 1AA".
            'postal_code' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z0-9 -]+$/'],
            'city' => ['nullable', 'string', 'max:120'],
        ];
    }
}
