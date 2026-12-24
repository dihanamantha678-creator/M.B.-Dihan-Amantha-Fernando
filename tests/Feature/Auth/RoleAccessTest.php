<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** C02 Roles and role-based access (FR-05, FR-06). */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A test-only page that only staff roles may open.
        Route::middleware(['web', 'auth', 'role:government_officer,admin'])
            ->get('/_test/staff-only', fn () => 'staff area');
    }

    public static function dashboards(): array
    {
        return [
            'civilian' => [Role::Civilian, 'Civilian dashboard'],
            'responder' => [Role::Responder, 'Emergency responder'],
            'department officer' => [Role::DepartmentOfficer, 'Department officer'],
            'government officer' => [Role::GovernmentOfficer, 'Government officer'],
            'admin' => [Role::Admin, 'Administrator'],
        ];
    }

    #[DataProvider('dashboards')]
    public function test_each_role_gets_its_own_dashboard(Role $role, string $heading): void
    {
        $user = User::factory()->create([
            'role' => $role,
            'department_id' => $role === Role::DepartmentOfficer
                ? Department::create(['name' => 'Police Department', 'code' => 'POLICE'])->id
                : null,
        ]);

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee($heading);
    }

    public function test_civilians_and_responders_are_blocked_from_staff_pages(): void
    {
        foreach ([Role::Civilian, Role::Responder, Role::DepartmentOfficer] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get('/_test/staff-only')
                ->assertForbidden();
        }
    }

    public function test_allowed_roles_can_open_staff_pages(): void
    {
        foreach ([Role::GovernmentOfficer, Role::Admin] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get('/_test/staff-only')
                ->assertOk()
                ->assertSee('staff area');
        }
    }
}
