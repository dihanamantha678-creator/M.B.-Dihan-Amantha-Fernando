<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Incidents shared with one more department (FR-64): who shared it, with which department, and why.
 * The department is also added to department_incident, like a routed one, so everything that
 * works for routed departments (their list, sending teams, the thread) works for it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incident_shares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            // Kept if the account is ever deleted: the share stays, without a name.
            $table->foreignId('shared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['incident_id', 'department_id']); // one share per department
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incident_shares');
    }
};
