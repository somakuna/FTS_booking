<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * User requests 14.12.2026.: a note per day that everyone sees on the
 * calendars, and a profile switch for showing Saturdays and Sundays.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_notes', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique(); // local date (Europe/Zagreb)
            $table->text('body'); // encrypted (APP_KEY), may name patients
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // last edited by
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('calendar_weekends')->default(true)->after('notify_daily_agenda');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('calendar_weekends');
        });
        Schema::dropIfExists('day_notes');
    }
};
