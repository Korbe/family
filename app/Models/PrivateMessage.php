<?php

namespace App\Models;

use App\Models\Concerns\HasPhotos;
use App\Models\Concerns\ViewableOnce;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

#[Fillable(['user_id', 'body', 'view_once'])]
class PrivateMessage extends Model implements HasMedia
{
    use HasPhotos, ViewableOnce;

    /** @var array<string, mixed> */
    protected $attributes = ['view_once' => false];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime', 'view_once' => 'boolean'];
    }

    /** @return BelongsTo<PrivateConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(PrivateConversation::class, 'private_conversation_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
