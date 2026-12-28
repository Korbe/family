<?php

namespace App\Http\Requests;

use App\Models\FeedMessage;
use App\Models\PrivateMessage;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMessageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['body' => ['present', 'nullable', 'string', 'max:4000']];
    }

    /** Ändert nur den Text. Leer darf er sein, solange ein Foto dabei ist. */
    public function apply(FeedMessage|PrivateMessage $message): void
    {
        $body = $this->validated('body');

        if ($body === null && ! $message->view_once && ! $message->hasMedia('photos')) {
            $this->validate(['body' => 'required'], ['body.required' => 'Schreib etwas oder lösche die Nachricht.']);
        }

        if ($body !== $message->body) {
            $message->forceFill(['body' => $body, 'edited_at' => now()])->save();
        }
    }
}
