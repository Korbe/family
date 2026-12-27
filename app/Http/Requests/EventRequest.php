<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class EventRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $format = $this->boolean('all_day') ? 'date_format:Y-m-d' : 'date_format:Y-m-d\TH:i:s\Z,Y-m-d\TH:i:s.v\Z';

        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'location' => ['nullable', 'string', 'max:160'],
            'all_day' => ['required', 'boolean'],
            'starts_at' => ['required', $format],
            'ends_at' => ['required', $format, 'after_or_equal:starts_at'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['ends_at.after_or_equal' => 'Das Ende liegt vor dem Beginn.'];
    }

    /** @return array<string, mixed> */
    public function eventData(): array
    {
        $data = $this->validated();
        $data['starts_at'] = Carbon::parse($data['starts_at'], 'UTC')->utc();
        $data['ends_at'] = Carbon::parse($data['ends_at'], 'UTC')->utc();

        if ($data['all_day']) {
            $data['ends_at'] = $data['ends_at']->endOfDay()->startOfSecond();
        }

        return $data;
    }
}
