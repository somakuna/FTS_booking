<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_exceptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete(); // null = all users
            $table->foreignId('location_id')->nullable()->constrained()->cascadeOnDelete(); // null = all locations
            $table->string('type', 20); // ExceptionType
            $table->date('date_from');
            $table->date('date_until'); // inclusive
            $table->time('time_from')->nullable(); // null = whole day
            $table->time('time_until')->nullable();
            $table->string('reason');
            $table->string('source', 20)->default('manual'); // ExceptionSource
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // A holiday deleted by hand stays deleted: holidays:sync skips trashed rows.
            $table->softDeletes();

            $table->index(['date_from', 'date_until']);
            $table->index(['source', 'date_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_exceptions');
    }
};
