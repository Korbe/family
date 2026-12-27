<?php

namespace App\Http\Requests;

use App\Support\PhotoRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without:photos', 'string', 'max:4000'],
            'photos' => ['nullable', 'array', 'max:'.config('family.uploads.photos_per_message')],
            'photos.*' => PhotoRules::file(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.required_without' => 'Schreib etwas oder wähle ein Foto aus.'];
    }
}
