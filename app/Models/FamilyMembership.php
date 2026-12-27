<?php

namespace App\Models;

use App\Enums\FamilyRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'role', 'last_read_feed_message_id', 'push_feed', 'push_private', 'push_reminders'])]
class FamilyMembership extends Model
{
    protected function casts(): array
    {
        return [
            'role' => FamilyRole::class,
            'push_feed' => 'boolean',
            'push_private' => 'boolean',
            'push_reminders' => 'boolean',
        ];
    }

    /** @return BelongsTo<Family, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
