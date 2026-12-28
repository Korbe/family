<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class EmailConfirmationTest extends TestCase
{
    use RefreshDatabase;

    /** Der Link, wie er wirklich in der Mail steht */
    private function mailedLink(): string
    {
        $html = Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage()->getHtmlBody();
        preg_match('~href="([^"]+/email/bestaetigen/[^"]+)"~', $html, $match);

        return html_entity_decode($match[1]);
    }

    public function test_registration_sends_a_link_that_works_without_login(): void
    {
        config(['family.open_registration' => true]);
        $this->post('/register', ['first_name' => 'Mia', 'last_name' => 'Muster', 'email' => 'mia@example.test'])->assertRedirect('/');
        $user = User::sole();
        $this->assertFalse($user->hasVerifiedEmail());
        $link = $this->mailedLink();
        $this->post('/logout');

        $this->get(str_replace('signature=', 'signature=0', $link))->assertRedirect('/login');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->get($link)->assertRedirect('/login')->assertSessionHas('status', 'Danke, die E-Mail-Adresse ist bestätigt.');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_expires(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $user->sendEmailVerificationNotification();
        $link = $this->mailedLink();
        $this->travel(8)->days();
        $this->get($link);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_changing_the_address_needs_a_new_confirmation(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $this->actingAs($user)->post('/konto/email-bestaetigen')->assertSessionHasNoErrors();
        $old = $this->mailedLink();

        $this->put('/user/profile-information', [
            'first_name' => 'Mia', 'last_name' => 'Muster', 'email' => 'richtig@example.test',
            'birth_date' => '1990-01-01', 'current_password' => 'test-passwort',
        ])->assertSessionHasNoErrors();
        $new = $this->mailedLink();

        $this->get($old)->assertRedirect('/konto');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->get('/konto')->assertInertia(fn (Page $page) => $page->where('auth.email_confirmed', false));
        $this->get($new)->assertRedirect('/konto');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_confirmed_people_get_no_further_mail(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->actingAs($user)->post('/konto/email-bestaetigen');
        $this->put('/user/profile-information', ['first_name' => 'Neu', 'last_name' => 'Name', 'email' => $user->email, 'birth_date' => '1990-01-01'])->assertSessionHasNoErrors();
        Notification::assertNotSentTo($user, ConfirmEmail::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
}
