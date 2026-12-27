<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['created_by', 'name'])]
class WichtelRound extends Model
{
    protected function casts(): array
    {
        return ['drawn_at' => 'datetime'];
    }

    /** @return BelongsTo<Family, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /** @return HasMany<WichtelParticipant, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(WichtelParticipant::class);
    }

    /**
     * Wer nach Entscheidung der Verwaltung nicht mitmacht.
     *
     * @return BelongsToMany<User, $this>
     */
    public function excluded(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'wichtel_exclusions');
    }
}
