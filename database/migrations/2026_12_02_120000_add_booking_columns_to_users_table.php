<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->char('color', 7)->default('#0891b2')->after('password');
            $table->boolean('online_booking_enabled')->default(true)->after('is_active');
            $table->date('online_booking_paused_from')->nullable()->after('online_booking_enabled');
            $table->date('online_booking_paused_until')->nullable()->after('online_booking_paused_from');
            $table->text('online_booking_message')->nullable()->after('online_booking_paused_until');
            $table->boolean('notify_new_booking')->default(true)->after('online_booking_message');
            $table->boolean('notify_cancellation')->default(true)->after('notify_new_booking');
            $table->boolean('notify_daily_agenda')->default(true)->after('notify_cancellation');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'color',
                'online_booking_enabled',
                'online_booking_paused_from',
                'online_booking_paused_until',
                'online_booking_message',
                'notify_new_booking',
                'notify_cancellation',
                'notify_daily_agenda',
            ]);
        });
    }
};
