<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\WichtelParticipant;
use App\Notifications\WichtelComplete;
use App\Notifications\WichtelDrawn;
use App\Notifications\WichtelStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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
            $this->get($this->url($this->family, 'feed'))->assertInertia(fn (Page $page) => $page->has('timeline.items', 2));
        }
        $this->actingAs($this->people[4])->get($this->path)->assertInertia(fn (Page $page) => $page->where('round.recipient', null));
        $this->get($this->url($this->family, 'feed'))->assertInertia(fn (Page $page) => $page->has('timeline.items', 1)
            ->where('timeline.items.0.body', fn (string $body) => str_starts_with($body, 'Das Wichteln ist gestartet!')));
    }

    public function test_a_wish_is_required_and_two_people_are_needed(): void
    {
        $this->startWithWishes(1);
        $this->actingAs($this->people[2])->put("{$this->path}/wunsch", ['wish' => '  '])->assertSessionHasErrors('wish');
        $this->actingAs($this->people[0])->post("{$this->path}/auslosung")->assertSessionHasErrors('draw');
        $this->assertNull($this->family->wichtelRounds()->sole()->drawn_at);

        [$a, $b] = $this->people;
        $this->actingAs($b)->put("{$this->path}/wunsch", ['wish' => 'Socken'])->assertSessionHasNoErrors();
        $this->actingAs($a)->post("{$this->path}/auslosung")->assertSessionHasNoErrors();
        $this->assertEquals([$a->id => $b->id, $b->id => $a->id], WichtelParticipant::pluck('recipient_id', 'user_id')->all());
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

    public function test_draw_sends_a_push_to_participants_without_revealing_the_recipient(): void
    {
        $this->fakePush();
        foreach ($this->people as $index => $person) {
            $person->updatePushSubscription("https://fcm.googleapis.com/{$index}", 'k', 'a');
        }
        $this->people[2]->memberships()->update(['push_reminders' => false]);
        $this->startWithWishes(3);
        // Der Start geht an die ganze Familie, außer an die Person mit abgeschalteten Erinnerungen.
        Notification::assertSentTo([$this->people[0], $this->people[1], $this->people[3], $this->people[4]], WichtelStarted::class);
        Notification::assertNotSentTo($this->people[2], WichtelStarted::class);
        Notification::assertSentTimes(WichtelDrawn::class, 0);
        $this->actingAs($this->people[0])->post($this->path, ['name' => 'Zweite'])->assertSessionHasErrors('name');
        Notification::assertSentTimes(WichtelStarted::class, 4);
        $this->actingAs($this->people[0])->post("{$this->path}/auslosung")->assertSessionHasNoErrors();

        Notification::assertSentTo([$this->people[0], $this->people[1]], WichtelDrawn::class, function (WichtelDrawn $push) {
            $payload = json_encode($push->toWebPush()->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $this->assertStringContainsString($this->path, $payload);
            foreach ($this->people as $person) {
                $this->assertStringNotContainsString($person->last_name, $payload);
            }

            return true;
        });
        // Abgeschaltet, und zwei ohne Wunsch.
        Notification::assertNotSentTo([$this->people[2], $this->people[3], $this->people[4]], WichtelDrawn::class);
    }

    public function test_admin_hears_when_every_member_has_a_wish(): void
    {
        $this->fakePush();
        [$admin, $ben, , $doris, $emil] = $this->people;
        foreach ([$admin, $ben] as $index => $person) {
            $person->updatePushSubscription("https://fcm.googleapis.com/{$index}", 'k', 'a');
        }
        $complete = fn () => SystemNotification::where('dedupe_key', 'like', '%:complete')->pluck('user_id')->all();

        $this->startWithWishes(4);
        $this->assertSame([], $complete());
        Notification::assertSentTimes(WichtelComplete::class, 0);

        $this->actingAs($emil)->put("{$this->path}/wunsch", ['wish' => 'Buch'])->assertSessionHasNoErrors();
        $this->assertSame([$admin->id], $complete());
        Notification::assertSentTo($admin, WichtelComplete::class);
        Notification::assertNotSentTo($ben, WichtelComplete::class);

        // Einen Wunsch zu ändern meldet nichts, auszusteigen nimmt die Meldung zurück.
        $this->put("{$this->path}/wunsch", ['wish' => 'Doch ein Spiel']);
        Notification::assertSentTimes(WichtelComplete::class, 1);
        $this->delete("{$this->path}/wunsch");
        $this->assertSame([], $complete());

        // Tritt die einzige Person ohne Wunsch aus, sind wieder alle dabei.
        $this->delete($this->url($this->family, 'mitgliedschaft'));
        $this->assertSame([$admin->id], $complete());
        Notification::assertSentTimes(WichtelComplete::class, 2);

        // Geht jemand mit Wunsch, war das schon gemeldet.
        $this->actingAs($doris)->delete($this->url($this->family, 'mitgliedschaft'));
        Notification::assertSentTimes(WichtelComplete::class, 2);
    }

    public function test_excluded_members_are_left_out(): void
    {
        $this->fakePush();
        [$admin, $ben, $clara, $doris, $kid] = $this->people;
        $kid->updatePushSubscription('https://fcm.googleapis.com/kid', 'k', 'a');
        $stranger = User::factory()->create();
        $notices = fn (string $key) => SystemNotification::where('dedupe_key', 'like', "%:{$key}")->pluck('user_id')->all();
        $select = fn (array $ids) => $this->actingAs($admin)->put("{$this->path}/auswahl", ['excluded' => $ids]);

        $this->actingAs($admin)->post($this->path, ['name' => 'Advent', 'excluded' => [$ben->id, $clara->id, $doris->id, $kid->id]])
            ->assertSessionHasErrors('excluded');
        $this->assertDatabaseCount('wichtel_rounds', 0);

        $this->post($this->path, ['name' => 'Advent', 'excluded' => [$kid->id, $stranger->id]])->assertSessionHasNoErrors();
        $this->assertSame([$kid->id], $this->family->wichtelRounds()->sole()->excluded()->pluck('users.id')->all());
        $this->assertEqualsCanonicalizing([$admin->id, $ben->id, $clara->id, $doris->id], $notices('start'));
        Notification::assertNotSentTo($kid, WichtelStarted::class);
        $this->get($this->path)->assertInertia(fn (Page $page) => $page
            ->where('excluded', [$kid->id])->has('members', 5)->has('round.missing', 4));

        $this->actingAs($kid)->put("{$this->path}/wunsch", ['wish' => 'Bagger'])->assertSessionHasErrors('wish');
        $this->get($this->path)->assertInertia(fn (Page $page) => $page
            ->where('round.excluded', true)->where('members', [])->where('excluded', []));
        $this->put("{$this->path}/auswahl", ['excluded' => []])->assertForbidden();

        // Alle übrigen haben einen Wunsch: Die Verwaltung erfährt es, obwohl das Kind keinen hat.
        foreach ([$admin, $ben, $clara, $doris] as $person) {
            $this->assertSame([], $notices('complete'));
            $this->actingAs($person)->put("{$this->path}/wunsch", ['wish' => 'Buch'])->assertSessionHasNoErrors();
        }
        $this->assertSame([$admin->id], $notices('complete'));

        // Kommt das Kind doch dazu, fehlt sein Wunsch, und es wird eingeladen.
        $select([])->assertSessionHasNoErrors();
        $this->assertSame([], $notices('complete'));
        $this->assertContains($kid->id, $notices('start'));
        Notification::assertSentTo($kid, WichtelStarted::class);

        // Beim Herausnehmen verschwindet ein vorhandener Wunsch.
        $select([$kid->id, $doris->id])->assertSessionHasNoErrors();
        $this->assertSame([$admin->id], $notices('complete'));
        $this->assertNotContains($doris->id, $notices('start'));
        $select([$ben->id, $clara->id, $doris->id, $kid->id])->assertSessionHasErrors('excluded');

        $this->post("{$this->path}/auslosung")->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing([$admin->id, $ben->id, $clara->id], WichtelParticipant::pluck('user_id')->all());
        $select([])->assertSessionHasErrors('draw');
        $this->delete($this->path);
        $this->assertDatabaseCount('wichtel_exclusions', 0);
    }

    public function test_an_excluded_member_leaving_reports_nothing(): void
    {
        [$admin, $ben, $clara, $doris, $kid] = $this->people;
        $this->actingAs($admin)->post($this->path, ['name' => 'Advent', 'excluded' => [$clara->id, $doris->id, $kid->id]]);
        foreach ([$admin, $ben] as $person) {
            $this->actingAs($person)->put("{$this->path}/wunsch", ['wish' => 'Buch']);
        }
        $notice = SystemNotification::where('dedupe_key', 'like', '%:complete')->sole()->id;
        $this->actingAs($kid)->delete($this->url($this->family, 'mitgliedschaft'));
        $this->assertSame($notice, SystemNotification::where('dedupe_key', 'like', '%:complete')->sole()->id);
        $this->assertDatabaseCount('wichtel_exclusions', 2);
    }
}
