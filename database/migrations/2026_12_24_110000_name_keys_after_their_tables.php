<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Names each DMEAS table's key after the table: users.id becomes users.user_id,
 * alerts.id becomes alerts.alert_id, and so on. A key then has the same name as the
 * foreign keys that point at it (alerts.alert_id <- sms_logs.alert_id).
 *
 * Only the names change: every row keeps its number, and the foreign keys that point
 * at a renamed key follow it by themselves.
 *
 * Laravel's own tables (cache, jobs, sessions...) and the two link tables
 * (routing_rules, department_incident) keep their id.
 */
return new class extends Migration
{
    /** table => its key's new name */
    private array $keys = [
        'users' => 'user_id',
        'departments' => 'department_id',
        'response_teams' => 'response_team_id',
        'disaster_types' => 'disaster_type_id',
        'incidents' => 'incident_id',
        'incident_media' => 'incident_media_id',
        'dispatches' => 'dispatch_id',
        'status_updates' => 'status_update_id',
        'alerts' => 'alert_id',
        'sms_logs' => 'sms_log_id',
        'notifications' => 'notification_id',
        'messages' => 'message_id',
        'announcements' => 'announcement_id',
        'activity_logs' => 'activity_log_id',
        'push_subscriptions' => 'push_subscription_id',
        'incident_shares' => 'incident_share_id',
        'facilities' => 'facility_id',
        'evacuation_routes' => 'evacuation_route_id',
    ];

    public function up(): void
    {
        foreach ($this->keys as $table => $key) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('id', $key));
        }
    }

    public function down(): void
    {
        foreach (array_reverse($this->keys) as $table => $key) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn($key, 'id'));
        }
    }
};
