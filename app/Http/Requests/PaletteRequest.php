<?php

namespace App\Http\Requests;

use App\Support\ColorPalette;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaletteRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'source' => ['required', Rule::in(['preset', 'favorite', 'mixer'])],
            'preset' => ['nullable', 'required_if:source,preset', Rule::in(array_keys(ColorPalette::PRESETS))],
            'color' => ['nullable', 'required_unless:source,preset', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    public function save(): void
    {
        $preset = $this->validated('source') === 'preset' ? $this->validated('preset') : null;
        $color = $preset ? ColorPalette::PRESETS[$preset]['color'] : $this->validated('color');

        $this->user()->palette()->updateOrCreate([], [
            'source' => $this->validated('source'),
            'preset' => $preset,
            ...ColorPalette::derive($color),
        ]);
    }
}
