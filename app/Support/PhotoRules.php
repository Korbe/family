<?php

namespace App\Support;

final class PhotoRules
{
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
