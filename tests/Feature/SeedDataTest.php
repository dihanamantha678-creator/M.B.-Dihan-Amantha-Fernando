<?php

namespace Tests\Feature;

use App\Enums\IncidentStatus;
use App\Enums\Role;
use App\Enums\TeamStatus;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Dispatch;
use App\Models\Incident;
use App\Models\IncidentShare;
use App\Models\Message;
use App\Models\ResponseTeam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** Checks that the sample data obeys the same rules as the real system. */
class SeedDataTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private static bool $seededForThisClass = false;

    /**
     * Laravel builds the test database once per run. Force a fresh, seeded
     * database for the first test in this class; the others reuse it.
     */
    protected function setUp(): void
    {
        if (! self::$seededForThisClass) {
            RefreshDatabaseState::$migrated = false;
        }

        parent::setUp();
        self::$seededForThisClass = true;
    }

    /** The next test class starts again from an empty database. */
    public static function tearDownAfterClass(): void
    {
        RefreshDatabaseState::$migrated = false;
        self::$seededForThisClass = false;
        parent::tearDownAfterClass();
    }

    public function test_there_is_a_demo_login_for_every_role(): void
    {
        foreach (Role::cases() as $role) {
            $this->assertTrue(User::where('role', $role)->exists(), "No demo user for {$role->value}");
        }

        $this->assertSame(5, Department::count());
    }

    public function test_every_incident_history_follows_the_allowed_stage_order(): void
    {
        Incident::with('statusUpdates')->each(function (Incident $incident) {
            $history = $incident->statusUpdates;

            $this->assertNull($history->first()->from_status);
            $this->assertSame(IncidentStatus::Reported, $history->first()->to_status);

            foreach ($history->skip(1) as $update) {
                $this->assertTrue(
                    $update->from_status->canMoveTo($update->to_status),
                    "Incident {$incident->id}: {$update->from_status->value} -> {$update->to_status->value} is not allowed"
                );
            }

            $this->assertSame($incident->status, $history->last()->to_status);
        });
    }

    public function test_sample_incidents_cover_all_25_districts(): void
    {
        $this->assertSame(25, Incident::distinct()->count('district'));
    }

    public function test_verified_incidents_are_routed_and_unverified_ones_are_not(): void
    {
        $this->assertSame(0, Incident::awaitingVerification()->has('departments')->count());
        $this->assertSame(0, Incident::where('status', IncidentStatus::UnderInvestigation)->doesntHave('departments')->count());
        $this->assertGreaterThan(0, Incident::awaitingVerification()->count());
    }

    public function test_no_team_is_on_two_live_incidents_and_busy_teams_have_live_work(): void
    {
        $ongoing = Dispatch::ongoing()->pluck('response_team_id');

        $this->assertSame($ongoing->count(), $ongoing->unique()->count());
        $this->assertEqualsCanonicalizing(
            $ongoing->all(),
            ResponseTeam::where('status', TeamStatus::Busy)->pluck('response_team_id')->all()
        );
    }

    public function test_sample_messages_and_announcements_come_from_people_allowed_to_send_them(): void
    {
        $messages = Message::with(['sender', 'incident'])->get();
        $this->assertGreaterThanOrEqual(5, $messages->count());

        foreach ($messages as $message) {
            $this->assertTrue(
                Gate::forUser($message->sender)->allows('readThread', $message->incident),
                "{$message->sender->email} may not write on incident #{$message->incident_id}"
            );
        }

        foreach (Announcement::with('sender')->get() as $announcement) {
            $this->assertTrue($announcement->sender->hasRole(Role::GovernmentOfficer, Role::Admin));
        }
    }

    public function test_the_sample_share_was_made_by_someone_allowed_to_share(): void
    {
        $share = IncidentShare::with(['incident.departments', 'sharer', 'department'])->sole();

        $this->assertSame('FIRE', $share->department->code);
        $this->assertTrue($share->incident->departments->contains('id', $share->department_id));
        $this->assertSame(Role::DepartmentOfficer, $share->sharer->role);
        // The sharer's own department was on the incident by the routing rules, not by a share.
        $this->assertTrue($share->incident->disasterType->departments->contains('id', $share->sharer->department_id));
    }

    public function test_no_sample_event_is_in_the_future(): void
    {
        $this->assertSame(0, Incident::where('created_at', '>', now())->count());
        $this->assertSame(0, DB::table('status_updates')->where('created_at', '>', now())->count());
    }
}
