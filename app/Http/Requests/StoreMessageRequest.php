<?php

namespace App\Http\Requests;

use App\Services\VideoSanitizer;
use App\Support\PhotoRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMessageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without:photos', 'string', 'max:4000'],
            'photos' => ['nullable', 'required_if_accepted:view_once', 'array', 'max:'.config('family.uploads.photos_per_message')],
            'photos.*' => Rule::forEach(fn (mixed $file) => PhotoRules::message($file)),
            'view_once' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $videos = collect($this->file('photos', []))
                ->filter(fn ($file) => $file instanceof UploadedFile && $file->isValid() && VideoSanitizer::isVideo($file));

            if ($videos->count() > 1) {
                $validator->errors()->add('photos', 'Höchstens ein Video in einer Nachricht.');
            }
        }];
    }

    /** @return array{body: string|null, view_once: bool} */
    public function message(): array
    {
        return ['body' => $this->validated('body'), 'view_once' => $this->boolean('view_once')];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'body.required_without' => 'Schreib etwas oder wähle ein Foto aus.',
            'photos.required_if_accepted' => 'Wähle zuerst ein Foto oder Video aus.',
        ];
    }
}
