<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\Report;
use App\Models\User;
use App\Services\DataEraser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->admin = User::factory()->create(['is_super_admin' => true]);
    }

    public function test_report_reaches_the_super_admin_and_status_comes_back(): void
    {
        $this->actingAs($this->user)->post('/meldungen', ['type' => 'wish', 'body' => 'Bitte Umfragen', 'page' => '/x'])->assertRedirect('/meldungen');
        $report = Report::sole();
        $this->assertNull($report->page);
        $this->assertNull($report->device);

        $props = $this->actingAs($this->admin)->get('/meldungen/eingang')->assertOk()->inertiaProps();
        $this->assertSame('Bitte Umfragen', $props['reports'][0]['body']);
        $this->assertSame($this->user->name, $props['reports'][0]['author']);
        $this->assertSame(1, $props['auth']['new_reports']);

        $this->put("/meldungen/{$report->id}", ['status' => 'quatsch'])->assertSessionHasErrors('status');
        $this->put("/meldungen/{$report->id}", ['status' => 'done'])->assertSessionHasNoErrors();
        $this->assertCount(0, $this->get('/meldungen/eingang')->inertiaProps('reports'));
        $this->assertCount(1, $this->get('/meldungen/eingang?erledigt=1')->inertiaProps('reports'));
        $this->assertSame('done', $this->actingAs($this->user)->get('/meldungen')->inertiaProps('reports.0.status'));

        $this->actingAs($this->admin)->delete("/meldungen/{$report->id}");
        $this->assertModelMissing($report);
    }

    public function test_others_see_neither_the_inbox_nor_foreign_reports(): void
    {
        $this->actingAs($this->user)->post('/meldungen', ['type' => 'bug', 'body' => 'geheim']);
        $report = Report::sole();
        // Familienverwaltung reicht nicht.
        $other = User::factory()->create();
        Family::factory()->withMembers($other, $this->user)->create();
        $this->actingAs($other)->get('/meldungen/eingang')->assertForbidden();
        $this->put("/meldungen/{$report->id}", ['status' => 'done'])->assertForbidden();
        $this->delete("/meldungen/{$report->id}")->assertForbidden();
        $props = $this->get('/meldungen')->assertOk()->inertiaProps();
        $this->assertSame([], $props['reports']);
        $this->assertNull($props['auth']['new_reports']);
    }

    public function test_bug_reports_contain_page_and_device_but_no_family_or_token(): void
    {
        $this->actingAs($this->user);
        foreach ([
            '/familie/01ABC/kalender?monat=2026-12' => '/kalender', '/familie/01ABC' => '/', '/einladung/geheimer-token' => '/einladung',
            'https://evil.test' => null, '/konto#x' => '/konto',
        ] as $page => $stored) {
            $this->withHeader('User-Agent', 'Testbrowser')->post('/meldungen', ['type' => 'bug', 'body' => 'x', 'page' => $page])->assertSessionHasNoErrors();
            $report = Report::latest('id')->first();
            $this->assertSame($stored, $report->page);
            $this->assertSame('Testbrowser', $report->device);
        }
        $this->post('/meldungen', ['type' => 'bug', 'body' => ' '])->assertSessionHasErrors('body');
        $this->assertCount(5, $this->get('/konto/daten')->json('meldungen'));

        app(DataEraser::class)->deleteUser($this->user->fresh());
        $this->assertDatabaseCount('reports', 0);
    }

    public function test_reply_opens_the_private_chat_with_a_draft(): void
    {
        $this->actingAs($this->user)->post('/meldungen', ['type' => 'wish', 'body' => "Bitte\nUmfragen"]);
        $report = Report::sole();
        $path = "/meldungen/{$report->id}/antwort";

        // Ohne gemeinsame Familie bleibt nur die E-Mail.
        $this->actingAs($this->admin)->post($path)->assertNotFound();
        $this->assertSame(['mail', $this->user->email], array_values(array_intersect_key($this->get('/meldungen/eingang')->inertiaProps('reports.0'), ['reply' => 1, 'email' => 1])));
        $this->assertDatabaseCount('private_conversations', 0);

        $family = Family::factory()->withMembers($this->admin, $this->user)->create();
        $this->assertSame(['chat', null], array_values(array_intersect_key($this->get('/meldungen/eingang')->inertiaProps('reports.0'), ['reply' => 1, 'email' => 1])));
        $target = $this->post($path)->headers->get('Location');
        $chat = $family->conversations()->sole();
        $this->assertStringEndsWith($this->url($family, "chats/{$chat->id}"), $target);
        $this->assertSame("Zu deinem Wunsch „Bitte Umfragen“:\n", $this->get($target)->assertOk()->inertiaProps('draft'));
        $this->assertNull($this->get($target)->inertiaProps('draft'));
        // Verschickt wird erst, wenn die Antwort abgesendet wird.
        $this->assertDatabaseCount('private_messages', 0);

        $this->actingAs($this->user)->post($path)->assertForbidden();
    }
}
