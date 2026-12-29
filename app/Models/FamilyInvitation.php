<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['invited_by', 'email', 'shared', 'token_hash', 'expires_at'])]
#[Hidden(['token_hash'])]
class FamilyInvitation extends Model
{
    protected function casts(): array
    {
        return ['shared' => 'boolean', 'expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    /** @return BelongsTo<Family, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /** @param Builder<$this> $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    public static function findOpenByToken(string $token): ?self
    {
        return self::query()->open()->where('token_hash', hash('sha256', $token))->first();
    }
}
