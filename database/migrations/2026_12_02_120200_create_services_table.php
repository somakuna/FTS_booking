<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_before_minutes')->default(0);
            $table->unsignedSmallInteger('buffer_after_minutes')->default(0);
            $table->char('color', 7)->default('#0891b2');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->unsignedSmallInteger('followup_after_days')->nullable();
            $table->text('patient_instructions')->nullable();
            // Policy overrides; null = global BookingSettings value.
            $table->unsignedSmallInteger('slot_step_minutes')->nullable();
            $table->unsignedSmallInteger('min_booking_notice_hours')->nullable();
            $table->unsignedSmallInteger('min_cancel_notice_hours')->nullable();
            $table->unsignedSmallInteger('max_booking_days')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('service_user', function (Blueprint $table) {
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['service_id', 'user_id']);
        });

        Schema::create('location_service', function (Blueprint $table) {
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['location_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_service');
        Schema::dropIfExists('service_user');
        Schema::dropIfExists('services');
    }
};
