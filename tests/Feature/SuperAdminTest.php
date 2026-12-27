<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_repeatable_and_the_link_leads_to_a_working_login(): void
    {
        $this->seed();
        $this->seed();
        $admin = User::sole();
        $this->assertTrue($admin->is_super_admin);
        $this->assertNull($admin->password);

        $data = ['token' => Password::createToken($admin), 'email' => $admin->email, 'password' => 'langes-passwort', 'password_confirmation' => 'langes-passwort'];
        $this->post('/reset-password', $data)->assertSessionHasNoErrors();
        $this->post('/login', ['email' => SuperAdminSeeder::EMAIL, 'password' => 'langes-passwort'])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);

        $hash = $admin->fresh()->password;
        $this->seed();
        $this->assertSame($hash, $admin->fresh()->password);
    }

    public function test_simple_password_exists_only_locally(): void
    {
        $this->app['env'] = 'production';
        (new SuperAdminSeeder)->run();
        $this->assertNull(User::sole()->password);

        $this->app['env'] = 'local';
        (new SuperAdminSeeder)->run();
        $this->assertTrue(Hash::check('password', User::sole()->password));
    }

    public function test_only_the_super_admin_founds_families(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/familien/neu')->assertInertia(fn ($page) => $page->where('auth.can_create_families', false));
        $this->post('/familien', ['name' => 'Nein'])->assertForbidden();

        $admin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($admin)->post('/familien', ['name' => 'Ja']);
        $this->assertSame('admin', $admin->membershipIn(Family::sole()->id)->role->value);
    }

    public function test_super_admin_has_no_access_to_foreign_families(): void
    {
        $family = Family::factory()->withMembers(User::factory()->create())->create();
        $this->actingAs(User::factory()->create(['is_super_admin' => true]))->get($this->url($family, 'feed'))->assertNotFound();
    }

    public function test_super_admin_flag_cannot_be_set_through_forms(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/user/profile-information', [
            'first_name' => 'A', 'last_name' => 'B', 'email' => $user->email, 'birth_date' => '1990-01-01', 'is_super_admin' => true,
        ])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->is_super_admin);
    }
}
