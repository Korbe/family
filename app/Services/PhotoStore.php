<?php

namespace App\Services;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

class PhotoStore
{
    public function __construct(private readonly PhotoSanitizer $sanitizer, private readonly VideoSanitizer $videos) {}

    /**
     * Verarbeitet die Bilder zuerst und legt Datensatz und Medien danach gemeinsam an.
     * So hält die Transaktion nicht während der Bildbearbeitung.
     *
     * @template T of HasMedia
     *
     * @param  array<int, UploadedFile>  $files
     * @param  Closure(): T  $create
     * @return T
     */
    public function createWithPhotos(array $files, Closure $create, string $collection = 'photos', ?int $square = null): HasMedia
    {
        $prepared = [];

        try {
            foreach ($files as $file) {
                // Ob Videos erlaubt sind, entscheidet die Prüfung der Anfrage.
                $prepared[] = $square === null && VideoSanitizer::isVideo($file)
                    ? $this->videos->sanitize($file)
                    : $this->sanitizer->sanitize($file, $square);
            }

            return DB::transaction(function () use ($prepared, $create, $collection) {
                $model = $create();

                foreach ($prepared as $photo) {
                    $extension = pathinfo($photo['path'], PATHINFO_EXTENSION);
                    $model->addMedia($photo['path'])
                        ->usingName($photo['name'])
                        ->usingFileName(Str::random(20).'.'.$extension)
                        ->withCustomProperties([
                            'width' => $photo['width'],
                            'height' => $photo['height'],
                            'gif' => $photo['gif'],
                            'video' => $photo['video'] ?? false,
                        ])
                        ->toMediaCollection($collection);
                }

                return $model;
            });
        } finally {
            foreach ($prepared as $photo) {
                if (is_file($photo['path'])) {
                    @unlink($photo['path']);
                }
            }
        }
    }
}
