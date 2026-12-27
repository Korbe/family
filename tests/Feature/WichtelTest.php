<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Models\WichtelParticipant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class WichtelTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, User> */
    private array $people;

    private Family $family;

    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->people = User::factory(5)->create()->all();
        $this->family = Family::factory()->withMembers(...$this->people)->create();
        $this->path = $this->url($this->family, 'wichteln');
    }

    private function startWithWishes(int $count): void
    {
        $this->actingAs($this->people[0])->post($this->path, ['name' => 'Advent'])->assertSessionHasNoErrors();
        foreach (array_slice($this->people, 0, $count) as $person) {
            $this->actingAs($person)->put("{$this->path}/wunsch", ['wish' => "Wunsch-{$person->id}"])->assertSessionHasNoErrors();
        }
    }

    public function test_everyone_gives_and_receives_exactly_once(): void
    {
        foreach (range(1, 15) as $ignored) {
            $this->startWithWishes(4);
            $this->actingAs($this->people[0])->post("{$this->path}/auslosung")->assertSessionHasNoErrors();
            $pairs = WichtelParticipant::pluck('recipient_id', 'user_id');
            $this->assertCount(4, $pairs);
            $this->assertEqualsCanonicalizing($pairs->keys()->all(), $pairs->values()->all());
            $pairs->each(fn ($recipient, $giver) => $this->assertNotSame($giver, $recipient));
            $this->delete($this->path)->assertSessionHasNoErrors();
        }
        $this->assertDatabaseCount('wichtel_participants', 0);
        $this->assertDatabaseCount('system_notifications', 0);
    }

    public function test_only_the_own_draw_and_wish_are_visible(): void
    {
        $this->startWithWishes(4);
        // Vor der Auslosung sieht auch die Verwaltung nur den eigenen Wunsch.
        $before = json_encode($this->actingAs($this->people[0])->get($this->path)->inertiaProps('round'));
        $this->assertSame(1, substr_count($before, 'Wunsch-'));

        $this->post("{$this->path}/auslosung");
        foreach (array_slice($this->people, 0, 4) as $person) {
            $recipient = WichtelParticipant::where('user_id', $person->id)->value('recipient_id');
            $round = $this->actingAs($person)->get($this->path)->inertiaProps('round');
            $this->assertSame($recipient, $round['recipient']['person']['id']);
            $this->assertSame("Wunsch-{$recipient}", $round['recipient']['wish']);
            $this->assertSame(2, substr_count(json_encode($round), 'Wunsch-'));
            $this->get($this->url($this->family, 'feed'))->assertInertia(fn (Page $page) => $page->has('timeline.items', 1));
        }
        $this->actingAs($this->people[4])->get($this->path)->assertInertia(fn (Page $page) => $page->where('round.recipient', null));
        $this->get($this->url($this->family, 'feed'))->assertInertia(fn (Page $page) => $page->has('timeline.items', 0));
    }

    public function test_a_wish_is_required_and_three_people_are_needed(): void
    {
        $this->startWithWishes(2);
        $this->actingAs($this->people[2])->put("{$this->path}/wunsch", ['wish' => '  '])->assertSessionHasErrors('wish');
        $this->actingAs($this->people[0])->post("{$this->path}/auslosung")->assertSessionHasErrors('draw');
        $this->assertNull($this->family->wichtelRounds()->sole()->drawn_at);
    }

    public function test_nothing_changes_after_the_draw(): void
    {
        $this->startWithWishes(3);
        $this->actingAs($this->people[0])->post("{$this->path}/auslosung");
        $pairs = WichtelParticipant::pluck('recipient_id', 'user_id')->all();

        $this->post("{$this->path}/auslosung")->assertSessionHasErrors('draw');
        $this->put("{$this->path}/wunsch", ['wish' => 'anders'])->assertSessionHasErrors('draw');
        $this->delete("{$this->path}/wunsch")->assertSessionHasErrors('draw');
        $this->actingAs($this->people[4])->put("{$this->path}/wunsch", ['wish' => 'zu spät'])->assertSessionHasErrors('draw');
        $this->assertSame($pairs, WichtelParticipant::pluck('recipient_id', 'user_id')->all());
    }

    public function test_only_admins_manage_and_only_one_round_runs(): void
    {
        $this->actingAs($this->people[1])->post($this->path, ['name' => 'x'])->assertForbidden();
        $this->startWithWishes(3);
        $this->actingAs($this->people[1])->post("{$this->path}/auslosung")->assertForbidden();
        $this->delete($this->path)->assertForbidden();
        $this->actingAs($this->people[0])->post($this->path, ['name' => 'Zweite'])->assertSessionHasErrors('name');
    }

    public function test_leaving_the_family_or_the_round_ends_participation(): void
    {
        $this->startWithWishes(4);
        $this->actingAs($this->people[1])->delete("{$this->path}/wunsch");
        $this->actingAs($this->people[2])->delete($this->url($this->family, 'mitgliedschaft'));
        $this->assertEqualsCanonicalizing([$this->people[0]->id, $this->people[3]->id], WichtelParticipant::pluck('user_id')->all());
    }
}
