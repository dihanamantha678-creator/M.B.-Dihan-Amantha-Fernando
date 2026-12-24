<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** C01 Registration (FR-01). */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Sanduni Perera',
            'email' => 'sanduni@example.com',
            'phone' => '0771234567',
            'district' => 'Colombo',
            'latitude' => '6.9147',
            'longitude' => '79.8520',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ], $overrides);
    }

    public function test_registration_page_loads(): void
    {
        $this->get('/register')->assertOk()->assertSee('Create a civilian account');
    }

    public function test_a_civilian_can_register_and_is_logged_in(): void
    {
        $this->post('/register', $this->validData())->assertRedirect(route('dashboard'));

        $user = User::where('email', 'sanduni@example.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(Role::Civilian, $user->role);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->assertNotSame('secret123', $user->password);
        $this->assertSame('6.9147000', $user->latitude);
        $this->assertTrue(ActivityLog::where('action', 'auth.registered')->exists());
    }

    public function test_the_district_centre_is_used_when_no_gps_location_is_given(): void
    {
        $this->post('/register', $this->validData(['district' => 'Kandy', 'latitude' => '', 'longitude' => '']));

        $user = User::where('email', 'sanduni@example.com')->firstOrFail();
        $this->assertSame('7.2906000', $user->latitude);
        $this->assertSame('80.6337000', $user->longitude);
    }

    public function test_nobody_can_register_as_an_admin_by_adding_a_role_field(): void
    {
        $this->post('/register', $this->validData(['role' => 'admin']));

        $this->assertSame(Role::Civilian, User::where('email', 'sanduni@example.com')->first()->role);
    }

    public function test_a_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'sanduni@example.com']);

        $this->post('/register', $this->validData())->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_bad_phone_weak_password_and_unknown_district_are_rejected(): void
    {
        $this->post('/register', $this->validData([
            'phone' => '12345',
            'password' => 'password',
            'password_confirmation' => 'password',
            'district' => 'Narnia',
        ]))->assertSessionHasErrors(['phone', 'password', 'district']);

        $this->assertSame(0, User::count());
    }

    public function test_a_location_outside_sri_lanka_is_rejected(): void
    {
        // London
        $this->post('/register', $this->validData(['latitude' => '51.5072', 'longitude' => '-0.1276']))
            ->assertSessionHasErrors(['latitude', 'longitude']);
    }
}
