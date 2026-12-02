<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_fields', function (Blueprint $table) {
            $table->id();
            $table->string('label');
            $table->text('help_text')->nullable();
            $table->string('type', 20); // FieldType
            $table->json('options')->nullable(); // select/radio choices
            $table->boolean('is_required')->default(false);
            $table->boolean('applies_to_all_services')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('booking_field_service', function (Blueprint $table) {
            $table->foreignId('booking_field_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->primary(['booking_field_id', 'service_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_field_service');
        Schema::dropIfExists('booking_fields');
    }
};
