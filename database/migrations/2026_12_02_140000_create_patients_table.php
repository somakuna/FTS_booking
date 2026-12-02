<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            // CipherSweet ciphertext (docs/07-pacijenti.md); null after anonymization.
            $table->text('first_name')->nullable();
            $table->text('last_name')->nullable();
            $table->text('email')->nullable();
            $table->text('phone')->nullable();
            $table->text('date_of_birth')->nullable();
            $table->dateTime('privacy_consent_at')->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('patients')->nullOnDelete();
            $table->dateTime('last_activity_at')->nullable();
            $table->dateTime('anonymized_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('last_activity_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
    }
};
