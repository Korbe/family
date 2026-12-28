<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Eine Person hat eine Nachricht zum einmal Ansehen geöffnet. */
#[Fillable(['user_id', 'opened_at', 'closed_at'])]
class MessageView extends Model
{
    /** So lange lädt ein geöffnetes Video höchstens nach. */
    public const MINUTES = 15;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @param Builder<MessageView> $query */
    public function scopeRunning(Builder $query): void
    {
        $query->whereNull('closed_at')->where('opened_at', '>', now()->subMinutes(self::MINUTES));
    }
}
