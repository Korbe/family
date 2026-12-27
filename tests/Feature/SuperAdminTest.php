<?php

namespace Tests\Feature;

use App\Models\Family;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_login_and_never_resets_it(): void
    {
        $this->seed();
        $this->post('/login', ['email' => 'korbitschl@gmail.com', 'password' => 'password'])->assertRedirect('/');
        $admin = User::sole();
        $this->assertAuthenticatedAs($admin);
        $this->assertTrue($admin->is_super_admin);

        // Das Deployment führt den Seeder jedes Mal aus.
        $admin->update(['email' => 'neu@example.test', 'password' => 'eigenes-passwort']);
        $this->seed();
        $this->assertTrue(Hash::check('eigenes-passwort', User::sole()->password));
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
