<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            // UTC. starts/ends = the service itself; blocked_* include buffers.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('blocked_from');
            $table->dateTime('blocked_until');
            $table->string('status', 30); // AppointmentStatus
            $table->string('source', 20); // AppointmentSource
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('custom_fields')->nullable(); // encrypted:array
            $table->boolean('outside_policy')->default(false);
            $table->char('verification_token_hash', 64)->nullable()->unique();
            $table->dateTime('verification_expires_at')->nullable();
            $table->char('manage_token_hash', 64)->nullable()->unique();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('patient_confirmed_at')->nullable();
            $table->dateTime('arrived_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable(); // patient | clinic
            $table->string('cancellation_reason')->nullable();
            $table->foreignId('followup_of_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'blocked_from']);
            $table->index(['location_id', 'starts_at']);
            $table->index(['patient_id', 'starts_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
