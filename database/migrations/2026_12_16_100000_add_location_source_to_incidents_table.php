<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where an incident's position came from, and how accurate it is (FR-11).
 * Officers need to know if the pin is a real GPS spot or only the district centre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->string('location_source', 20)->nullable()->after('location_note');
            // The browser's own estimate, in metres. Only known for GPS positions.
            $table->unsignedInteger('location_accuracy_m')->nullable()->after('location_source');
        });
    }

    public function down(): void
    {
        Schema::table('incidents', function (Blueprint $table) {
            $table->dropColumn(['location_source', 'location_accuracy_m']);
        });
    }
};
