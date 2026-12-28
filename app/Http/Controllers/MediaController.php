<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\FeedMessage;
use App\Models\GalleryPhoto;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Support\CurrentFamily;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController extends Controller
{
    public function show(Request $request, CurrentFamily $current, Family $family, Media $media, string $size): BinaryFileResponse
    {
        $owner = $media->model;

        $allowed = match (true) {
            $owner instanceof FeedMessage, $owner instanceof GalleryPhoto => $owner->family_id === $family->id,
            $owner instanceof PrivateMessage => $owner->conversation->family_id === $family->id
                && $request->user()->can('view', $owner->conversation),
            default => false,
        };
        abort_unless($allowed, 404);

        if ($owner instanceof GalleryPhoto || ! $owner->view_once) {
            return $this->send($media, $size === 'thumb' ? 'thumb' : '');
        }

        abort_unless($size === 'original' && $owner->mediaOpenFor($request->user()->id), 404);
        $response = $this->send($media);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function memberAvatar(Family $family, User $member): BinaryFileResponse
    {
        return $this->send($member->getFirstMedia('avatar') ?? abort(404));
    }

    public function ownAvatar(Request $request): BinaryFileResponse
    {
        return $this->send($request->user()->getFirstMedia('avatar') ?? abort(404));
    }

    private function send(Media $media, string $conversion = ''): BinaryFileResponse
    {
        $path = $media->getPath($conversion);
        abort_unless(is_file($path), 404);

        // MOV-Dateien spielt Chrome nur unter diesem Namen ab.
        $headers = $media->getCustomProperty('video') ? ['Content-Type' => 'video/mp4'] : [];

        return response()->file($path, $headers)->setPrivate()->setMaxAge(3600);
    }
}
