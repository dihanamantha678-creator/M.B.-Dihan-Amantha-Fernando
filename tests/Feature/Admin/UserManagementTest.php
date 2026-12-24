<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\Department;
use App\Models\ResponseTeam;
use App\Models\User;
use App\Notifications\StaffAccountCreated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** C02 admin user management (FR-07), with activity logging (FR-08) and access checks (NFR-04). */
class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Department $fire;

    private ResponseTeam $fireCrew;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake(); // no real emails during tests

        $this->admin = User::factory()->create(['role' => Role::Admin]);
        $this->fire = Department::create(['name' => 'Fire and Rescue Services', 'code' => 'FIRE']);
        $this->fireCrew = ResponseTeam::create(['department_id' => $this->fire->id, 'name' => 'Fire Crew 1']);
    }

    private function staffForm(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Kasun Silva',
            'email' => 'kasun@example.com',
            'phone' => '0771234567',
            'role' => Role::DepartmentOfficer->value,
            'district' => 'Colombo',
            'department_id' => $this->fire->id,
            'response_team_id' => '',
        ], $overrides);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'civilian' => [Role::Civilian],
            'responder' => [Role::Responder],
            'department officer' => [Role::DepartmentOfficer],
            'government officer' => [Role::GovernmentOfficer],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_admins_can_manage_users(Role $role): void
    {
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->actingAs($user)->post('/admin/users', $this->staffForm())->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'kasun@example.com']);
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/admin/users')->assertRedirect(route('login'));
    }

    public function test_admin_can_list_and_search_users(): void
    {
        User::factory()->create(['name' => 'Nimal Perera', 'email' => 'nimal@example.com']);
        User::factory()->create(['name' => 'Ruwan Jayasuriya', 'email' => 'ruwan@example.com']);

        $this->actingAs($this->admin)->get('/admin/users?search=nimal')
            ->assertOk()
            ->assertSee('Nimal Perera')
            ->assertDontSee('Ruwan Jayasuriya');
    }

    public function test_new_staff_member_is_emailed_a_set_password_link(): void
    {
        $this->actingAs($this->admin)->post('/admin/users', $this->staffForm())
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('status');

        $officer = User::where('email', 'kasun@example.com')->firstOrFail();
        $this->assertSame(Role::DepartmentOfficer, $officer->role);
        $this->assertSame($this->fire->id, $officer->department_id);
        $this->assertTrue($officer->is_active);

        Notification::assertSentTo($officer, StaffAccountCreated::class, function (StaffAccountCreated $mail) use ($officer) {
            // The link carries a real one-time token for this person.
            return Password::tokenExists($officer, $mail->token)
                && str_contains($mail->toMail($officer)->actionUrl, '/reset-password/'.$mail->token);
        });

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'action' => 'admin.user_created',
            'subject_id' => $officer->id,
        ]);
    }

    public function test_a_responder_needs_a_team_and_gets_the_teams_department(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/users', $this->staffForm(['role' => 'responder', 'department_id' => '']))
            ->assertSessionHasErrors('response_team_id');

        $this->actingAs($this->admin)
            ->post('/admin/users', $this->staffForm(['role' => 'responder', 'department_id' => '', 'response_team_id' => $this->fireCrew->id]))
            ->assertSessionHasNoErrors();

        $responder = User::where('email', 'kasun@example.com')->firstOrFail();
        $this->assertSame($this->fireCrew->id, $responder->response_team_id);
        $this->assertSame($this->fire->id, $responder->department_id);
    }

    public function test_a_department_officer_needs_a_department(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/users', $this->staffForm(['department_id' => '']))
            ->assertSessionHasErrors('department_id');
    }

    public function test_a_government_officer_gets_no_department_or_team(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/users', $this->staffForm(['role' => 'government_officer', 'response_team_id' => $this->fireCrew->id]))
            ->assertSessionHasNoErrors();

        $officer = User::where('email', 'kasun@example.com')->firstOrFail();
        $this->assertNull($officer->department_id);
        $this->assertNull($officer->response_team_id);
    }

    public function test_admins_cannot_create_civilians_or_reuse_an_email(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/users', $this->staffForm(['role' => 'civilian']))
            ->assertSessionHasErrors('role');

        User::factory()->create(['email' => 'kasun@example.com']);

        $this->actingAs($this->admin)
            ->post('/admin/users', $this->staffForm(['email' => 'KASUN@example.com']))
            ->assertSessionHasErrors('email');
    }

    public function test_admin_can_move_an_officer_to_another_department(): void
    {
        $police = Department::create(['name' => 'Police Department', 'code' => 'POLICE']);
        $officer = User::factory()->create([
            'role' => Role::DepartmentOfficer,
            'department_id' => $this->fire->id,
            'email' => 'kasun@example.com',
        ]);

        $this->actingAs($this->admin)
            ->put("/admin/users/{$officer->id}", $this->staffForm(['department_id' => $police->id]))
            ->assertRedirect(route('admin.users.edit', $officer));

        $this->assertSame($police->id, $officer->fresh()->department_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin.user_updated', 'subject_id' => $officer->id]);
    }

    public function test_admins_cannot_change_their_own_role(): void
    {
        $this->actingAs($this->admin)
            ->put("/admin/users/{$this->admin->id}", $this->staffForm([
                'email' => $this->admin->email,
                'role' => 'government_officer',
                'department_id' => '',
            ]))
            ->assertSessionHasErrors('role');

        $this->assertSame(Role::Admin, $this->admin->fresh()->role);
    }

    public function test_admin_can_deactivate_and_reactivate_an_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}/deactivate");
        $this->assertFalse($user->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin.user_deactivated', 'subject_id' => $user->id]);

        $this->actingAs($this->admin)->patch("/admin/users/{$user->id}/reactivate");
        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin.user_reactivated', 'subject_id' => $user->id]);
    }

    public function test_admins_cannot_deactivate_themselves(): void
    {
        $this->actingAs($this->admin)
            ->patch("/admin/users/{$this->admin->id}/deactivate")
            ->assertSessionHas('error');

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_a_deactivated_user_is_logged_out_on_their_next_click(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/dashboard')->assertOk();

        $user->update(['is_active' => false]); // an admin deactivates the account meanwhile

        $this->get('/dashboard')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_names_are_escaped_so_scripts_cannot_run(): void
    {
        User::factory()->create(['name' => '<script>alert(1)</script>']);

        $this->actingAs($this->admin)->get('/admin/users')
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_there_is_no_way_to_delete_an_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($this->admin)->delete("/admin/users/{$user->id}")->assertMethodNotAllowed();
        $this->assertModelExists($user);
    }
}
