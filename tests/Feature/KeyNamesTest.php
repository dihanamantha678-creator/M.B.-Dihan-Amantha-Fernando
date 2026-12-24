<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Department;
use App\Models\Incident;
use App\Models\Notification;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Notification as LaravelNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Every DMEAS table's key is named after the table (users.user_id, alerts.alert_id...). */
class KeyNamesTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = [
        'users' => 'user_id', 'departments' => 'department_id', 'response_teams' => 'response_team_id',
        'disaster_types' => 'disaster_type_id', 'incidents' => 'incident_id', 'incident_media' => 'incident_media_id',
        'dispatches' => 'dispatch_id', 'status_updates' => 'status_update_id', 'alerts' => 'alert_id',
        'sms_logs' => 'sms_log_id', 'notifications' => 'notification_id', 'messages' => 'message_id',
        'announcements' => 'announcement_id', 'activity_logs' => 'activity_log_id',
        'push_subscriptions' => 'push_subscription_id', 'incident_shares' => 'incident_share_id',
        'facilities' => 'facility_id', 'evacuation_routes' => 'evacuation_route_id',
        'department_incident' => 'department_incident_id', 'routing_rules' => 'routing_rule_id',
    ];

    public function test_each_table_names_its_key_after_itself(): void
    {
        foreach (self::KEYS as $table => $key) {
            $this->assertTrue(Schema::hasColumn($table, $key), "$table.$key");
            $this->assertFalse(Schema::hasColumn($table, 'id'), "$table still has id");
        }
    }

    public function test_no_dmeas_table_has_a_plain_id_column_left(): void
    {
        // Laravel's own tables keep theirs; announcement_reads has a two-column key.
        $laravel = ['cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions'];
        $tables = collect(DB::select('select table_name as t from information_schema.tables where table_schema = database()'))->pluck('t');

        foreach ($tables->diff($laravel) as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'id'), "$table still has id");
        }
        $this->assertSame(['announcement_id', 'user_id'], collect(DB::select(
            "select column_name as c from information_schema.key_column_usage
             where table_schema = database() and table_name = 'announcement_reads' and constraint_name = 'PRIMARY' order by ordinal_position"
        ))->pluck('c')->all());
    }

    public function test_every_foreign_key_points_at_a_renamed_key(): void
    {
        $references = DB::select(
            'select table_name as t, column_name as c, referenced_table_name as rt, referenced_column_name as rc
             from information_schema.key_column_usage
             where table_schema = database() and referenced_table_name is not null'
        );

        $this->assertNotEmpty($references);
        foreach ($references as $ref) {
            $this->assertSame(self::KEYS[$ref->rt], $ref->rc, "{$ref->t}.{$ref->c} -> {$ref->rt}.{$ref->rc}");
        }
    }

    public function test_relationships_use_the_key_names(): void
    {
        $this->assertSame('department_id', (new Department)->users()->getForeignKeyName());
        $this->assertSame('incident_id', (new Alert)->incident()->getForeignKeyName());
        $this->assertSame('incident_id', (new Alert)->incident()->getOwnerKeyName());
        $this->assertSame('reported_by', (new Incident)->reporter()->getForeignKeyName());
        $this->assertSame('incident_id', (new Incident)->departments()->getForeignPivotKeyName());
        $this->assertSame('department_id', (new Incident)->departments()->getRelatedPivotKeyName());
    }

    public function test_id_is_kept_as_a_short_name_for_the_key(): void
    {
        $user = User::factory()->create();

        $this->assertSame($user->user_id, $user->id);
        $this->assertSame($user->user_id, $user->getKey());
        $this->assertTrue(User::find($user->id)->is($user));
    }

    public function test_laravels_notification_centre_saves_into_notification_id(): void
    {
        $user = User::factory()->create();
        $user->notify(new class extends LaravelNotification
        {
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            public function toArray(object $notifiable): array
            {
                return ['message' => 'Test'];
            }
        });

        $saved = $user->notifications()->sole();
        $this->assertInstanceOf(Notification::class, $saved);
        $this->assertSame(36, strlen($saved->notification_id));
        $this->assertSame($saved->notification_id, $saved->id);

        $saved->markAsRead();
        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_the_push_package_saves_into_push_subscription_id(): void
    {
        $user = User::factory()->create();
        $subscription = $user->updatePushSubscription('https://push.example.test/abc', 'key', 'token');

        $this->assertInstanceOf(PushSubscription::class, $subscription);
        $this->assertNotNull($subscription->push_subscription_id);
        $this->assertSame(1, $user->pushSubscriptions()->count());

        $user->deletePushSubscription('https://push.example.test/abc');
        $this->assertSame(0, $user->pushSubscriptions()->count());
    }
}
