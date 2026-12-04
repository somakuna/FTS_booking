<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calendar subscription per staff member (docs/06-admin.md → Pretplata na
 * kalendar): hash for the lookup, encrypted copy to show the link again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('calendar_feed_token_hash', 64)->nullable()->unique()->after('notify_daily_agenda');
            $table->text('calendar_feed_token_encrypted')->nullable()->after('calendar_feed_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['calendar_feed_token_hash']);
            $table->dropColumn(['calendar_feed_token_hash', 'calendar_feed_token_encrypted']);
        });
    }
};
