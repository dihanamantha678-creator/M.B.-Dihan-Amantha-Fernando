<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two link tables name their key after the table too, like every other DMEAS table:
 * department_incident.id becomes department_incident_id and routing_rules.id becomes
 * routing_rule_id. Nothing points at these keys, and every row keeps its number.
 * (announcement_reads has no key column of its own: its key is announcement_id + user_id.)
 */
return new class extends Migration
{
    private array $keys = [
        'department_incident' => 'department_incident_id',
        'routing_rules' => 'routing_rule_id',
    ];

    public function up(): void
    {
        foreach ($this->keys as $table => $key) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn('id', $key));
        }
    }

    public function down(): void
    {
        foreach ($this->keys as $table => $key) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->renameColumn($key, 'id'));
        }
    }
};
