<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Support\ColorPalette;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class MailTest extends TestCase
{
    use RefreshDatabase;

    private function sent(): Email
    {
        return Mail::mailer()->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }

    private function personIn(string $color): User
    {
        $user = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'O’Neil & <b>Co</b>']);
        $user->palette()->updateOrCreate([], ['source' => 'favorite', 'preset' => null, ...ColorPalette::derive($color)]);

        return $user->fresh();
    }

    public function test_invitation_uses_the_colors_of_the_inviter(): void
    {
        $anna = $this->personIn('#FFD84D');
        $anna->forceFill(['is_super_admin' => true])->save();
        $family = Family::factory()->withMembers($anna)->create();
        $this->actingAs($anna)->post($this->url($family, 'einladungen'), ['email' => 'neu@example.test'])->assertSessionHasNoErrors();

        $mail = $this->sent();
        $html = $mail->getHtmlBody();
        $this->assertSame('neu@example.test', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString('background:#FFD84D;color:'.$anna->palette->text_color, $html);
        $this->assertStringContainsString('background:'.$anna->palette->accent_color, $html);
        $this->assertStringNotContainsString('<b>Co</b>', $html);
        $this->assertStringContainsString('/einladung/', $mail->getTextBody());
        // Das Logo steckt in der Mail, damit nichts nachgeladen wird.
        $this->assertStringContainsString('src="cid:', $html);
        $this->assertCount(1, $mail->getAttachments());
    }

    public function test_password_reset_uses_the_own_colors_and_a_working_link(): void
    {
        $anna = $this->personIn('#34407A');
        $this->post('/forgot-password', ['email' => $anna->email])->assertSessionHasNoErrors();

        $html = $this->sent()->getHtmlBody();
        $this->assertStringContainsString('background:#34407A', $html);
        preg_match('~href="([^"]+/reset-password/[^"]+)"~', $html, $match);
        $this->get(html_entity_decode($match[1]))->assertOk();
    }
}
