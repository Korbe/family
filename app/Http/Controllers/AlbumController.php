<?php

namespace App\Http\Controllers;

use App\Models\Family;
use App\Models\GalleryAlbum;
use App\Services\GalleryOrder;
use App\Support\CurrentFamily;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AlbumController extends Controller
{
    public function store(Request $request, CurrentFamily $current): RedirectResponse
    {
        $current->family->albums()->create($this->name($request) + ['created_by' => $request->user()->id]);

        return back()->with('status', 'Album angelegt.');
    }

    public function update(Request $request, Family $family, GalleryAlbum $album): RedirectResponse
    {
        Gate::authorize('update', $album);
        $album->update($this->name($request));

        return back()->with('status', 'Album umbenannt.');
    }

    public function destroy(Family $family, GalleryAlbum $album, GalleryOrder $order): RedirectResponse
    {
        Gate::authorize('delete', $album);
        $order->deleteAlbum($family, $album);

        return redirect()->route('family.gallery', $family)->with('status', 'Album gelöscht. Die Fotos sind jetzt in der Galerie.');
    }

    /** @return array{name: string} */
    private function name(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:80']]);
    }
}
