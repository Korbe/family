<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['created_by', 'name'])]
class GalleryAlbum extends Model
{
    /** @return HasMany<GalleryPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(GalleryPhoto::class, 'album_id');
    }

    /** Das vorderste Foto. @return HasOne<GalleryPhoto, $this> */
    public function cover(): HasOne
    {
        return $this->hasOne(GalleryPhoto::class, 'album_id')->ofMany(['position' => 'max', 'id' => 'max']);
    }
}
