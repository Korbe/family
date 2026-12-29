<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use App\Services\FamilyMembers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function register(array $data = [])
    {
        return $this->post('/register', $data + ['first_name' => 'Mia', 'last_name' => 'Muster', 'email' => 'Mia@Example.test']);
    }

    public function test_register_by_invitation_onboard_and_log_in_again(): void
    {
        $admin = User::factory()->create();
        $family = Family::factory()->withMembers($admin)->create();
        [, $token] = app(FamilyMembers::class)->invite($family, $admin, null);
        $this->get("/einladung/{$token}");

        $this->register()->assertRedirect('/');
        $user = User::where('email', 'mia@example.test')->sole();
        $this->assertSame('mia@example.test', $user->email);
        $this->assertNull($user->password);

        $this->get('/')->assertRedirect('/onboarding');
        $this->get('/onboarding')->assertInertia(fn (Page $page) => $page->component('Onboarding')->where('step', 1));
        $this->post('/onboarding/passwort', ['password' => 'sieben7', 'password_confirmation' => 'sieben7'])->assertSessionHasErrors('password');
        $this->post('/onboarding/passwort', ['password' => 'achtlang', 'password_confirmation' => 'achtlang'])->assertRedirect('/onboarding');
        $this->assertTrue(Hash::check('achtlang', $user->fresh()->password));

        $this->post('/onboarding/profil', [])->assertSessionHasErrors('birth_date')->assertSessionDoesntHaveErrors(['phone', 'street', 'house_number', 'postal_code', 'city']);
        $this->post('/onboarding/profil', ['birth_date' => '1990-05-04', 'street' => 'Hauptstraße', 'house_number' => '5', 'postal_code' => '8010', 'city' => 'Graz'])->assertRedirect('/onboarding');
        $this->assertSame("Hauptstraße 5\n8010 Graz", $user->profile()->sole()->address());
        // Jede echte Anfrage lädt das Konto neu, der Test behält es sonst im Speicher.
        $this->app['auth']->forgetGuards();
        $this->post('/onboarding/farbe', ['source' => 'mixer', 'color' => '#ffd84d'])->assertRedirect('/onboarding');
        $this->app['auth']->forgetGuards();
        $this->post('/onboarding/abschluss')->assertRedirect('/');

        $this->get('/')->assertRedirect($this->url($family, 'feed'));

        $this->post('/logout')->assertRedirect('/login')->assertHeader('Clear-Site-Data');
        $this->assertGuest();
        $this->post('/login', ['email' => 'mia@example.test', 'password' => 'achtlang'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_steps_cannot_be_skipped_and_password_cannot_be_reset_through_onboarding(): void
    {
        $user = User::factory()->registered()->create();
        $this->actingAs($user);

        $this->post('/onboarding/abschluss')->assertStatus(409);
        $this->post('/onboarding/farbe', ['source' => 'preset', 'preset' => 'see'])->assertStatus(409);

        $this->actingAs(User::factory()->create())
            ->post('/onboarding/passwort', ['password' => 'neues-passwort', 'password_confirmation' => 'neues-passwort'])->assertStatus(409);
    }

    public function test_account_without_password_cannot_log_in(): void
    {
        $user = User::factory()->registered()->create();
        $this->post('/login', ['email' => $user->email, 'password' => ''])->assertSessionHasErrors();
        $this->post('/login', ['email' => $user->email, 'password' => 'irgendwas'])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_family_area_is_closed_until_onboarding_is_done(): void
    {
        $user = User::factory()->registered()->create();
        $family = Family::factory()->withMembers($user)->create();

        $this->actingAs($user)->get($this->url($family, 'feed'))->assertRedirect('/onboarding');
        $this->actingAs($user)->getJson($this->url($family, 'feed/neu?after=0&after_notice=0'))->assertStatus(409);
    }

    public function test_invitation_joins_once_and_only_as_member(): void
    {
        $admin = User::factory()->create();
        $family = Family::factory()->withMembers($admin)->create();
        [, $token] = app(FamilyMembers::class)->invite($family, $admin, null);

        $this->get("/einladung/{$token}")->assertInertia(fn (Page $page) => $page->where('family_name', $family->name));
        $this->register();
        $mia = User::where('email', 'mia@example.test')->sole();
        $this->assertSame('member', $mia->membershipIn($family->id)->role->value);

        $other = User::factory()->create();
        $this->actingAs($other)->post("/einladung/{$token}")->assertRedirect("/einladung/{$token}");
        $this->assertNull($other->membershipIn($family->id));
    }

    public function test_existing_user_joins_a_second_family_and_expired_links_fail(): void
    {
        [$admin, $user] = User::factory(2)->create();
        Family::factory()->withMembers($user)->create();
        $second = Family::factory()->withMembers($admin)->create();
        [$expired, $oldToken] = app(FamilyMembers::class)->invite($second, $admin, null);
        $expired->update(['expires_at' => now()->subMinute()]);
        [, $token] = app(FamilyMembers::class)->invite($second, $admin, null);

        $this->actingAs($user)->post("/einladung/{$oldToken}");
        $this->assertSame(1, $user->families()->count());
        $this->actingAs($user)->post("/einladung/{$token}")->assertRedirect($this->url($second, 'feed'));
        $this->assertSame(2, $user->families()->count());
    }

    public function test_group_link_admits_several_people_for_24_hours(): void
    {
        $admin = User::factory()->create(['is_super_admin' => true]);
        $family = Family::factory()->withMembers($admin)->create();
        $create = function () use ($admin, $family) {
            $this->actingAs($admin)->post($this->url($family, 'einladungen'), ['shared' => true])->assertSessionHasNoErrors();

            return parse_url(session('invite_link'), PHP_URL_PATH);
        };
        $this->actingAs($admin)->post($this->url($family, 'einladungen'), ['shared' => true, 'email' => 'mia@example.test'])->assertSessionHasErrors('email');

        $link = $create();
        $this->get($this->url($family, 'einstellungen'))->assertInertia(fn (Page $page) => $page->where('invitations.0.shared', true));
        [$ben, $clara, $late, $next] = User::factory(4)->create();
        $this->travel(23)->hours();
        foreach ([$ben, $clara] as $user) {
            $this->actingAs($user)->post($link)->assertRedirect($this->url($family, 'feed'));
            $this->assertSame('member', $user->membershipIn($family->id)->role->value);
        }
        $this->travel(61)->minutes();
        $this->actingAs($late)->post($link)->assertRedirect($link);
        $this->assertNull($late->membershipIn($family->id));

        // Wer entfernt wurde, kommt über den offenen Link nicht zurück. Freiwilliges Verlassen beendet ihn nicht.
        $link = $create();
        $members = app(FamilyMembers::class);
        $members->remove($clara->membershipIn($family->id), $clara);
        $this->actingAs($next)->post($link)->assertRedirect($this->url($family, 'feed'));
        $members->remove($ben->membershipIn($family->id), $admin);
        $this->actingAs($ben)->post($link)->assertRedirect($link);
        $this->assertNull($ben->membershipIn($family->id));
    }

    public function test_registration_needs_an_invitation(): void
    {
        $this->get('/login')->assertInertia(fn (Page $page) => $page->where('can_register', false));
        $this->register()->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
