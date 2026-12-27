<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['direct_key', 'last_message_at'])]
class PrivateConversation extends Model
{
    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public static function directKey(int $a, int $b): string
    {
        return min($a, $b).':'.max($a, $b);
    }

    /** @return BelongsTo<Family, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'private_conversation_participants')
            ->withPivot('last_read_message_id')->withTimestamps();
    }

    /** @return HasMany<PrivateMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(PrivateMessage::class);
    }

    /** @return HasOne<PrivateMessage, $this> */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(PrivateMessage::class)->latestOfMany();
    }
}
