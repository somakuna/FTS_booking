<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * New staff get no notification mails until they turn them on (user
 * request 05.12.2026.: as little mail as possible). Existing staff keep
 * their settings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_new_booking')->default(false)->change();
            $table->boolean('notify_cancellation')->default(false)->change();
            $table->boolean('notify_daily_agenda')->default(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('notify_new_booking')->default(true)->change();
            $table->boolean('notify_cancellation')->default(true)->change();
            $table->boolean('notify_daily_agenda')->default(true)->change();
        });
    }
};
