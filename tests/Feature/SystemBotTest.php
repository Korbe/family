<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\SystemNotification;
use App\Models\User;
use App\Notifications\BirthdayReminder;
use App\Services\SystemBot;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SystemBotTest extends TestCase
{
    use RefreshDatabase;

    private User $anna;

    private User $ben;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->anna, $this->ben] = User::factory(2)->create();
        $this->anna->profile()->update(['birth_date' => '1990-01-03']);
        $this->ben->profile()->update(['birth_date' => '1985-07-15']);
        $this->family = Family::factory()->withMembers($this->ben, $this->anna)->create();
    }

    private function run7(string $today): int
    {
        return app(SystemBot::class)->remindOfBirthdays(CarbonImmutable::parse($today, 'Europe/Vienna'));
    }

    public function test_reminder_is_created_exactly_once_seven_days_before(): void
    {
        $this->assertSame(0, $this->run7('2026-12-26'));
        $this->assertSame(1, $this->run7('2026-12-27'));
        $this->assertSame(0, $this->run7('2026-12-27'));
        $this->assertSame(0, $this->run7('2026-12-28'));
        $this->assertSame(0, $this->run7('2027-01-03'));

        $notice = SystemNotification::sole();
        $this->assertSame($this->anna->id, $notice->user_id);
        $this->assertSame('Dein Geburtstag ist bald! Noch sieben Tage.', $notice->body);
        $this->assertSame(1, $this->run7('2027-12-27'));
    }

    public function test_missed_run_is_caught_up_with_correct_days(): void
    {
        $this->run7('2026-12-30');
        $this->assertSame('Dein Geburtstag ist bald! Noch vier Tage.', SystemNotification::sole()->body);
    }

    public function test_only_the_recipient_sees_the_reminder(): void
    {
        $this->run7('2026-12-27');

        $feed = $this->url($this->family, 'feed');
        $poll = $this->url($this->family, 'feed/neu?after=0&after_notice=0');
        $this->actingAs($this->anna)->get($feed)->assertSee('Noch sieben Tage');
        $this->getJson($poll)->assertJsonCount(1, 'items');
        $this->actingAs($this->ben)->get($feed)->assertDontSee('Noch sieben Tage');
        $this->getJson($poll)->assertJsonCount(0, 'items');
        $this->getJson($this->url($this->family, 'feed/aeltere?before=999'))->assertJsonCount(0, 'items');
        $this->assertDatabaseCount('feed_messages', 0);
    }

    public function test_every_family_gets_the_notice_but_only_one_push_is_sent(): void
    {
        $this->fakePush();
        Family::factory()->withMembers($this->anna)->create();
        $this->anna->updatePushSubscription('https://fcm.googleapis.com/a', 'k', 'a');

        $this->assertSame(2, $this->run7('2026-12-27'));
        Notification::assertSentToTimes($this->anna, BirthdayReminder::class, 1);
        Notification::assertNotSentTo($this->ben, BirthdayReminder::class);
    }

    public function test_the_daily_run_is_scheduled(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('family:birthday-reminders')->assertSuccessful();
        $this->artisan('family:birthday-reminders')->assertSuccessful();
        $this->artisan('family:cleanup')->assertSuccessful();
    }
}
