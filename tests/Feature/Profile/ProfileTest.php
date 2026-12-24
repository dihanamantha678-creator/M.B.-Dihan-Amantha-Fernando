<?php

namespace Tests\Feature\Profile;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** C01 Profile, home location and password change (FR-03). */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function details(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sanduni Perera',
            'email' => 'sanduni@example.com',
            'phone' => '0771234567',
            'district' => 'Colombo',
            'latitude' => '6.9147',
            'longitude' => '79.8520',
        ], $overrides);
    }

    public function test_the_profile_page_loads_for_a_logged_in_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('My profile')->assertSee($user->email);
    }

    public function test_guests_cannot_open_the_profile_page(): void
    {
        $this->get('/profile')->assertRedirect(route('login'));
    }

    public function test_a_user_can_update_details_and_home_location(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', $this->details(['district' => 'Galle', 'latitude' => '6.0535', 'longitude' => '80.2210']))
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status');

        $user->refresh();
        $this->assertSame('Sanduni Perera', $user->name);
        $this->assertSame('Galle', $user->district);
        $this->assertSame('6.0535000', $user->latitude);
        $this->assertTrue(ActivityLog::where('action', 'profile.updated')->exists());
    }

    public function test_an_empty_location_uses_the_district_centre(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', $this->details(['district' => 'Jaffna', 'latitude' => '', 'longitude' => '']));

        $this->assertSame('9.6615000', $user->fresh()->latitude);
    }

    public function test_keeping_your_own_email_is_allowed_but_taking_someone_elses_is_not(): void
    {
        $user = User::factory()->create(['email' => 'mine@example.com']);
        User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($user)->put('/profile', $this->details(['email' => 'mine@example.com']))->assertSessionHasNoErrors();
        $this->actingAs($user)->put('/profile', $this->details(['email' => 'taken@example.com']))->assertSessionHasErrors('email');
    }

    public function test_the_profile_form_cannot_change_role_or_department(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile', $this->details(['role' => 'admin', 'department_id' => 1, 'is_active' => 0]));

        $user->refresh();
        $this->assertSame(Role::Civilian, $user->role);
        $this->assertNull($user->department_id);
        $this->assertTrue($user->is_active);
    }

    public function test_a_location_outside_sri_lanka_is_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->put('/profile', $this->details(['latitude' => '1.3521', 'longitude' => '103.8198'])) // Singapore
            ->assertSessionHasErrors(['latitude', 'longitude']);
    }

    public function test_the_password_can_be_changed_with_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'password',
            'password' => 'newsecret456',
            'password_confirmation' => 'newsecret456',
        ])->assertSessionHasNoErrors()->assertRedirect(route('profile.edit'));

        $this->assertTrue(Hash::check('newsecret456', $user->fresh()->password));
        $this->assertTrue(ActivityLog::where('action', 'auth.password_changed')->exists());
    }

    public function test_a_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put('/profile/password', [
            'current_password' => 'not-my-password',
            'password' => 'newsecret456',
            'password_confirmation' => 'newsecret456',
        ])->assertSessionHasErrorsIn('password', 'current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
