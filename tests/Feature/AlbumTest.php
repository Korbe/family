<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\GalleryAlbum;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AlbumTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $ben;

    private User $carl;

    private Family $family;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->admin, $this->ben, $this->carl] = User::factory(3)->create()->all();
        $this->family = Family::factory()->withMembers($this->admin, $this->ben, $this->carl)->create();
        $this->url = $this->url($this->family, 'galerie');
        $this->actingAs($this->ben);
    }

    private function album(string $name = 'Sommer'): GalleryAlbum
    {
        $this->post("{$this->url}/alben", ['name' => $name])->assertSessionHasNoErrors();

        return $this->family->albums()->latest('id')->firstOrFail();
    }

    /** @return array<int, int> IDs, vorderstes Foto zuerst */
    private function upload(int $count, ?int $album = null): array
    {
        return collect(range(1, $count))->map(fn () => $this->postJson($this->url, array_filter([
            'photo' => UploadedFile::fake()->image('a.jpg', 40, 40), 'album_id' => $album,
        ]))->assertCreated()->json('id'))->reverse()->values()->all();
    }

    /** @return array<int, int> */
    private function order(?GalleryAlbum $album = null): array
    {
        return array_column($this->get($album ? "{$this->url}/alben/{$album->id}" : $this->url)->assertOk()->inertiaProps('photos'), 'id');
    }

    private function place(int $photo, ?int $album, ?int $after)
    {
        return $this->putJson("{$this->url}/{$photo}/platz", ['album_id' => $album, 'after' => $after]);
    }

    public function test_photos_can_be_reordered_by_every_member(): void
    {
        [$a, $b, $c, $d] = $this->upload(4);
        $this->actingAs($this->carl);

        $this->place($d, null, $a)->assertOk();
        $this->assertSame([$a, $d, $b, $c], $this->order());
        $this->place($a, null, $c)->assertOk();
        $this->assertSame([$d, $b, $c, $a], $this->order());
        $this->place($c, null, null)->assertOk();
        $this->assertSame([$c, $d, $b, $a], $this->order());
        $this->place($c, null, $c)->assertJsonValidationErrors('after');
        // Neue Fotos kommen weiterhin nach vorne.
        [$new] = $this->upload(1);
        $this->assertSame([$new, $c, $d, $b, $a], $this->order());
    }

    public function test_order_stays_correct_with_equal_positions(): void
    {
        [$a, $b, $c, $d] = $this->upload(4);
        $this->family->photos()->update(['position' => 5]);
        $this->place($a, null, $c)->assertOk();
        $this->assertSame([$b, $c, $a, $d], $this->order());
    }

    public function test_photos_move_between_gallery_and_albums(): void
    {
        $album = $this->album();
        [$a, $b] = $this->upload(2);
        [$x, $y] = $this->upload(2, $album->id);
        $this->assertSame([$a, $b], $this->order());
        $this->assertSame([$x, $y], $this->order($album));

        $albums = $this->place($a, $album->id, $x)->assertOk()->json('albums');
        $this->assertSame(3, $albums[0]['count']);
        $this->assertNotNull($albums[0]['cover']);
        $this->assertSame([$b], $this->order());
        $this->assertSame([$x, $a, $y], $this->order($album));

        $this->place($y, null, null)->assertOk();
        $this->assertSame([$y, $b], $this->order());
    }

    public function test_deleting_an_album_keeps_its_photos(): void
    {
        $album = $this->album();
        [$a] = $this->upload(1);
        [$x, $y] = $this->upload(2, $album->id);
        $this->delete("{$this->url}/alben/{$album->id}")->assertRedirect($this->url);
        $this->assertSame([$x, $y, $a], $this->order());
    }

    public function test_only_creator_and_admin_change_an_album(): void
    {
        $album = $this->album();
        $path = "{$this->url}/alben/{$album->id}";
        $this->post("{$this->url}/alben", ['name' => ''])->assertSessionHasErrors('name');
        $this->actingAs($this->carl)->put($path, ['name' => 'x'])->assertForbidden();
        $this->delete($path)->assertForbidden();
        $this->actingAs($this->admin)->put($path, ['name' => 'Winter'])->assertSessionHasNoErrors();
        $this->assertSame('Winter', $album->fresh()->name);
    }

    public function test_older_photos_follow_the_order(): void
    {
        foreach (range(1, 50) as $position) {
            $this->family->photos()->create(['user_id' => $this->ben->id, 'position' => 100 - $position]);
        }
        $first = $this->order();
        $this->assertCount(48, $first);
        $older = array_column($this->getJson("{$this->url}/aeltere?before={$first[47]}")->assertOk()->json('photos'), 'id');
        $this->assertSame($this->family->photos()->orderByDesc('position')->pluck('id')->all(), [...$first, ...$older]);
    }
}
