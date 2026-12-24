<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per device where a person turned on browser push (FR-30), from the
 * laravel-notification-channels/webpush package. A person can have several devices.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->morphs('subscribable', 'push_subscriptions_subscribable_morph_idx'); // the user
            // The device's address at its push service (Google, Mozilla, Microsoft, Apple). It holds
            // a secret token, so it is never shown on any page.
            $table->string('endpoint', 1024)->charset('ascii')->unique();
            $table->string('public_key')->nullable(); // the browser's key: each message is encrypted with it
            $table->string('auth_token')->nullable();
            $table->string('content_encoding')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
    }
};
