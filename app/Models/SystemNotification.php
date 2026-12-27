<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Hinweis des System-Bots, nur für user_id sichtbar. Meldungen an alle haben eine Zeile je Mitglied. */
#[Fillable(['user_id', 'type', 'dedupe_key', 'body'])]
class SystemNotification extends Model
{
    public const JOINED = 'joined';

    /** @return BelongsTo<Family, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }
}
