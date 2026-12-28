<?php

namespace App\Models\Concerns;

use App\Models\MessageView;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait ViewableOnce
{
    /** @return HasMany<MessageView, $this> */
    public function views(): HasMany
    {
        return $this->hasMany(MessageView::class);
    }

    /** Fotos und Videos zum einmal Ansehen bekommt nur, wer sie gerade geöffnet hat. */
    public function mediaOpenFor(int $userId): bool
    {
        return ! $this->view_once || $this->views()->running()->where('user_id', $userId)->exists();
    }

    /** Für Push und Chatliste */
    public function mediaLabel(): ?string
    {
        $media = $this->getMedia('photos');

        return match (true) {
            $media->isEmpty() => null,
            $media->contains(fn ($item) => (bool) $item->getCustomProperty('video')) => 'Video',
            default => 'Foto',
        };
    }
}
