<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Image\Enums\CropPosition;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;
use Throwable;

/**
 * Kodiert hochgeladene Bilder neu. Dabei fallen Metadaten wie GPS-Koordinaten
 * und an die Datei angehängte Fremddaten weg. GIFs bleiben unverändert, weil sie sonst
 * ihre Animation verlieren würden.
 */
class PhotoSanitizer
{
    /** @return array{path: string, name: string, width: int, height: int, gif: bool} */
    public function sanitize(UploadedFile $file, ?int $square = null): array
    {
        $size = @getimagesize($file->getRealPath());

        if ($size === false) {
            throw ValidationException::withMessages(['photos' => 'Diese Datei ist kein lesbares Bild.']);
        }

        [$width, $height, $type] = $size;

        if ($width * $height > config('family.uploads.max_megapixels') * 1_000_000) {
            throw ValidationException::withMessages(['photos' => 'Dieses Bild hat zu viele Pixel. Bitte verkleinere es zuerst.']);
        }

        $directory = storage_path('app/private/tmp');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        if ($type === IMAGETYPE_GIF && $square === null) {
            $path = $directory.'/'.Str::uuid().'.gif';
            copy($file->getRealPath(), $path);

            return ['path' => $path, 'name' => 'gif', 'width' => $width, 'height' => $height, 'gif' => true];
        }

        $extension = $type === IMAGETYPE_JPEG ? 'jpg' : 'webp';
        $path = $directory.'/'.Str::uuid().'.'.$extension;
        $this->raiseMemoryLimit();

        try {
            $image = Image::load($file->getRealPath());

            if ($square !== null) {
                $edge = min($image->getWidth(), $image->getHeight());
                $image->crop($edge, $edge, CropPosition::Center)->resize(min($square, $edge), min($square, $edge));
            } else {
                $image->fit(Fit::Max, config('family.uploads.max_edge'), config('family.uploads.max_edge'));
            }

            $image->quality(85)->save($path);
        } catch (Throwable $exception) {
            @unlink($path);
            report($exception);

            throw ValidationException::withMessages(['photos' => 'Das Bild konnte nicht verarbeitet werden.']);
        }

        [$width, $height] = getimagesize($path);

        return ['path' => $path, 'name' => 'foto', 'width' => $width, 'height' => $height, 'gif' => false];
    }

    private function raiseMemoryLimit(): void
    {
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit > 0 && $limit < 768 * 1024 * 1024) {
            ini_set('memory_limit', '768M');
        }
    }
}
