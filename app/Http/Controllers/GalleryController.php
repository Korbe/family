<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\GalleryAlbum;
use App\Models\GalleryPhoto;
use App\Services\GalleryOrder;
use App\Services\PhotoStore;
use App\Support\CurrentFamily;
use App\Support\PhotoRules;
use App\Support\Present;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class GalleryController extends Controller
{
    private const PAGE_SIZE = 48;

    public function index(Request $request, CurrentFamily $current): Response
    {
        return $this->render($request, $current, null);
    }

    public function album(Request $request, CurrentFamily $current, Family $family, GalleryAlbum $album): Response
    {
        return $this->render($request, $current, $album->id);
    }

    public function older(Request $request, CurrentFamily $current): JsonResponse
    {
        $data = $request->validate(['before' => ['required', 'integer', 'min:1']]);
        $before = $current->family->photos()->findOrFail($data['before']);

        return response()->json($this->page($request, $current, $before->album_id, $before));
    }

    /** Ein Foto je Anfrage, damit große Uploads einzeln fortschreiten und einzeln scheitern. */
    public function store(Request $request, CurrentFamily $current, PhotoStore $photos, GalleryOrder $order): JsonResponse
    {
        $request->validate(['photo' => ['required', ...PhotoRules::file()], 'album_id' => $this->albumRule($current)]);
        $user = $request->user();
        $albumId = $request->integer('album_id') ?: null;
        $photo = $photos->createWithPhotos(
            [$request->file('photo')],
            fn () => $current->family->photos()->create([
                'user_id' => $user->id, 'album_id' => $albumId, 'position' => $order->front($current->family, $albumId),
            ]),
        );

        return response()->json(Present::galleryPhoto($photo->refresh()->load(['media', 'user']), $current, $user), 201);
    }

    public function update(Request $request, Family $family, GalleryPhoto $photo): RedirectResponse
    {
        Gate::authorize('update', $photo);
        $photo->update($request->validate(['caption' => ['nullable', 'string', 'max:200']]));

        return back()->with('status', 'Beschriftung gespeichert.');
    }

    /** Verschieben und sortieren dürfen alle Mitglieder, die Galerie gehört der Familie gemeinsam. */
    public function place(Request $request, CurrentFamily $current, Family $family, GalleryPhoto $photo, GalleryOrder $order): JsonResponse
    {
        $data = $request->validate([
            'album_id' => ['present', ...$this->albumRule($current)],
            'after' => ['present', 'nullable', 'integer'],
        ]);
        $order->place($family, $photo, $data['album_id'], $data['after']);

        return response()->json(['albums' => $this->albums($request, $current)]);
    }

    public function destroy(Family $family, GalleryPhoto $photo): RedirectResponse
    {
        Gate::authorize('delete', $photo);
        $photo->delete();

        return back()->with('status', 'Foto gelöscht.');
    }

    private function render(Request $request, CurrentFamily $current, ?int $albumId): Response
    {
        return Inertia::render('Gallery', $this->page($request, $current, $albumId) + [
            'albums' => fn () => $this->albums($request, $current),
            'album_id' => $albumId,
        ]);
    }

    /** @return array<int, mixed> */
    private function albumRule(CurrentFamily $current): array
    {
        return ['nullable', 'integer', Rule::exists('gallery_albums', 'id')->where('family_id', $current->family->id)];
    }

    /** @return array<int, array<string, mixed>> */
    private function albums(Request $request, CurrentFamily $current): array
    {
        return $current->family->albums()->withCount('photos')->with('cover.media')->orderByDesc('id')->get()
            ->map(fn (GalleryAlbum $album) => Present::album($album, $current, $request->user()))->all();
    }

    /** @return array<string, mixed> */
    private function page(Request $request, CurrentFamily $current, ?int $albumId, ?GalleryPhoto $before = null): array
    {
        $rows = $current->family->photos()->with(['media', 'user'])
            ->where('album_id', $albumId)
            ->when($before, fn ($query) => $query->where(fn ($query) => $query
                ->where('position', '<', $before->position)
                ->orWhere(fn ($query) => $query->where('position', $before->position)->where('id', '<', $before->id))))
            ->orderByDesc('position')->orderByDesc('id')->limit(self::PAGE_SIZE + 1)->get();

        return [
            'photos' => $rows->take(self::PAGE_SIZE)
                ->map(fn (GalleryPhoto $photo) => Present::galleryPhoto($photo, $current, $request->user()))->values(),
            'has_more' => $rows->count() > self::PAGE_SIZE,
        ];
    }
}
