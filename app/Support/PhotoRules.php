<?php

namespace App\Support;

use App\Services\VideoSanitizer;
use Illuminate\Http\UploadedFile;

final class PhotoRules
{
    /** Fotos und Videos in Nachrichten @return array<int, string> */
    public static function message(mixed $file): array
    {
        return $file instanceof UploadedFile && $file->isValid() && VideoSanitizer::isVideo($file)
            ? ['file', 'max:'.config('family.uploads.max_video_kilobytes')]
            : self::file();
    }

    /** Was der Server wirklich annimmt, das PHP-Limit kann niedriger sein. */
    public static function videoMegabytes(): int
    {
        return intdiv(min(config('family.uploads.max_video_kilobytes') * 1024, (int) UploadedFile::getMaxFilesize()), 1024 * 1024);
    }

    /** @return array<int, string> */
    public static function file(bool $gif = true): array
    {
        // "mimes" prüft den Dateiinhalt, nicht die Endung. SVG ist bewusst ausgeschlossen.
        return [
            'file',
            $gif ? 'mimes:jpg,jpeg,png,webp,gif' : 'mimes:jpg,jpeg,png,webp',
            'max:'.config('family.uploads.max_kilobytes'),
        ];
    }
}
