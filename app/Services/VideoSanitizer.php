<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Entfernt Aufnahmeort und andere Metadaten aus MP4- und MOV-Dateien, ohne sie neu zu kodieren.
 *
 * Solche Dateien bestehen aus Blöcken: vier Byte Länge, vier Byte Name, Inhalt. Metadaten-Blöcke
 * werden mit Nullen überschrieben und in "free" (Leerraum) umbenannt. Ihre Länge bleibt gleich, weil
 * die Verweise auf Bild und Ton sonst nicht mehr stimmen.
 */
class VideoSanitizer
{
    /** Alles andere auf oberster Ebene stammt vom Hersteller des Geräts. */
    private const TOP = ['ftyp', 'moov', 'mdat', 'free', 'skip', 'wide', 'moof', 'mfra', 'sidx', 'styp', 'pdin'];

    /** HEIC- und AVIF-Fotos sind gleich aufgebaut. */
    private const IMAGE_BRANDS = ['heic', 'heix', 'heim', 'heis', 'hevc', 'hevx', 'mif1', 'msf1', 'avif', 'avis'];

    /** @var array{int, int}|null */
    private ?array $size = null;

    public static function isVideo(UploadedFile $file): bool
    {
        $head = (string) @file_get_contents($file->getRealPath(), length: 12);

        return substr($head, 4, 4) === 'ftyp' && ! in_array(substr($head, 8, 4), self::IMAGE_BRANDS, true);
    }

    /** @return array{path: string, name: string, width: int, height: int, gif: bool, video: bool} */
    public function sanitize(UploadedFile $file): array
    {
        $directory = storage_path('app/private/tmp');
        if (! is_dir($directory)) {
            mkdir($directory, 0700, true);
        }
        $path = $directory.'/'.Str::uuid().'.mp4';
        copy($file->getRealPath(), $path);
        $this->size = null;

        $handle = fopen($path, 'r+b');
        try {
            $names = $this->topLevel($handle);
        } finally {
            fclose($handle);
        }

        if ($this->size === null || ! in_array('mdat', $names, true)) {
            @unlink($path);

            throw ValidationException::withMessages(['photos' => 'Dieses Video ist beschädigt oder hat ein unbekanntes Format.']);
        }

        return ['path' => $path, 'name' => 'video', 'width' => $this->size[0], 'height' => $this->size[1], 'gif' => false, 'video' => true];
    }

    /**
     * @param  resource  $handle
     * @return array<int, string>
     */
    private function topLevel($handle): array
    {
        $names = [];
        $end = fstat($handle)['size'];
        $position = 0;

        foreach ($this->boxes($handle, 0, $end) as [$name, $start, $body, $next]) {
            $names[] = $name;
            $position = $next;
            if ($name === 'moov') {
                $this->movie($handle, $body, $next);
            } elseif (! in_array($name, self::TOP, true)) {
                $this->blank($handle, $start, $body, $next);
            }
        }

        // Manche Geräte hängen eigene Daten ohne gültigen Block an.
        ftruncate($handle, $position);

        return $names;
    }

    /** @param resource $handle */
    private function movie($handle, int $from, int $to): void
    {
        foreach ($this->boxes($handle, $from, $to) as [$name, $start, $body, $next]) {
            if (in_array($name, ['udta', 'meta', 'uuid'], true)) {
                $this->blank($handle, $start, $body, $next);
            } elseif ($name === 'trak') {
                $this->track($handle, $start, $body, $next);
            }
        }
    }

    /** @param resource $handle */
    private function track($handle, int $trackStart, int $from, int $to): void
    {
        $type = null;
        $size = null;

        foreach ($this->boxes($handle, $from, $to) as [$name, $start, $body, $next]) {
            if ($name === 'tkhd') {
                $size = $this->dimensions($handle, $next);
            } elseif ($name === 'mdia') {
                foreach ($this->boxes($handle, $body, $next) as [$inner, , $innerBody]) {
                    if ($inner === 'hdlr') {
                        $type = substr($this->read($handle, $innerBody, 12), 8, 4);
                    }
                }
            } elseif (in_array($name, ['udta', 'meta', 'uuid'], true)) {
                $this->blank($handle, $start, $body, $next);
            }
        }

        if ($type === 'vide') {
            $this->size ??= $size;
        } elseif ($type === 'meta') {
            // Spur mit laufenden Messwerten, etwa vom iPhone
            $this->blank($handle, $trackStart, $from, $to);
        }
    }

    /**
     * @param  resource  $handle
     * @return array{int, int}
     */
    private function dimensions($handle, int $end): array
    {
        $tail = $this->read($handle, $end - 44, 44);
        $number = fn (int $offset): int => strlen($tail) === 44 ? unpack('N', $tail, $offset)[1] : 0;
        $width = max(1, $number(36) >> 16);
        $height = max(1, $number(40) >> 16);

        // Hochkant gefilmt: Die Drehung steht in der Matrix, nicht in den Maßen.
        return $number(0) === 0 && $number(4) !== 0 ? [$height, $width] : [$width, $height];
    }

    /**
     * @param  resource  $handle
     * @return iterable<int, array{string, int, int, int}> Name, Anfang, Anfang des Inhalts, Ende
     */
    private function boxes($handle, int $from, int $to): iterable
    {
        while ($from + 8 <= $to) {
            $head = $this->read($handle, $from, 16);
            $length = unpack('N', $head)[1];
            $name = substr($head, 4, 4);
            $body = $from + 8;

            if ($length === 1 && strlen($head) === 16) {
                $length = unpack('J', $head, 8)[1];
                $body = $from + 16;
            } elseif ($length === 0) {
                $length = $to - $from;
            }

            $next = $from + $length;
            if ($next < $body || $next > $to || ! preg_match('/^[\x20-\x7E\xA9]{4}$/', $name)) {
                return;
            }

            yield [$name, $from, $body, $next];
            $from = $next;
        }
    }

    /** @param resource $handle */
    private function read($handle, int $offset, int $length): string
    {
        fseek($handle, $offset);

        return (string) fread($handle, $length);
    }

    /** @param resource $handle */
    private function blank($handle, int $start, int $body, int $end): void
    {
        fseek($handle, $start + 4);
        fwrite($handle, 'free');
        fseek($handle, $body);
        for ($left = $end - $body; $left > 0; $left -= 65536) {
            fwrite($handle, str_repeat("\0", min($left, 65536)));
        }
    }
}
