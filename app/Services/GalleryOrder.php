<?php

namespace App\Services;

use App\Models\Family;
use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Reihenfolge der Fotos in der Galerie und in Alben. Die höchste position steht vorne. */
class GalleryOrder
{
    /** Platz ganz vorne. Nur innerhalb einer Transaktion verwenden. */
    public function front(Family $family, ?int $albumId): int
    {
        $this->lock($family);

        return (int) $family->photos()->where('album_id', $albumId)->max('position') + 1;
    }

    /** Legt ein Foto in ein Album (null = keines), direkt hinter $afterId oder ganz nach vorne. */
    public function place(Family $family, GalleryPhoto $photo, ?int $albumId, ?int $afterId): void
    {
        DB::transaction(function () use ($family, $photo, $albumId, $afterId) {
            $position = $this->front($family, $albumId);

            if ($afterId !== null) {
                $after = $family->photos()->where('album_id', $albumId)->whereKeyNot($photo->id)->find($afterId)
                    ?? throw ValidationException::withMessages(['after' => 'Die Galerie hat sich inzwischen geändert. Bitte lade sie neu.']);
                // Alles bis einschließlich $after rückt vor. Bei gleicher position steht die höhere ID vorne.
                $family->photos()->where('album_id', $albumId)
                    ->where(fn ($query) => $query->where('position', '>', $after->position)
                        ->orWhere(fn ($query) => $query->where('position', $after->position)->where('id', '>=', $after->id)))
                    ->toBase()->increment('position', 2);
                $position = $after->position + 1;
            }

            $photo->update(['album_id' => $albumId, 'position' => $position]);
        });
    }

    /** Die Fotos bleiben erhalten und kommen in ihrer Reihenfolge nach vorne in die Galerie. */
    public function deleteAlbum(Family $family, GalleryAlbum $album): void
    {
        DB::transaction(function () use ($family, $album) {
            $offset = $this->front($family, null);
            $family->photos()->where('album_id', $album->id)->toBase()
                ->update(['position' => DB::raw('position + '.$offset), 'album_id' => null]);
            $album->delete();
        });
    }

    private function lock(Family $family): void
    {
        Family::query()->whereKey($family->id)->lockForUpdate()->value('id');
    }
}
