<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/03-model-podataka.md → email_templates, sent_reminders, mail_logs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('event', 40);
            $table->string('recipient', 20);
            $table->string('subject');
            $table->text('body_markdown');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('offset_minutes')->nullable();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['event', 'is_active']);
        });

        Schema::create('sent_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('email_template_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['appointment_id', 'email_template_id']);
        });

        Schema::create('mail_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('email_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40);
            $table->text('recipient_email')->nullable(); // encrypted
            $table->string('subject')->nullable();
            $table->string('status', 20);
            $table->text('error')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['event', 'created_at']);
            $table->index(['patient_id', 'created_at']);
        });

        // The manage link must go into every mail (reminders, moved …), but
        // the plain token was only known at creation: keep it encrypted with
        // APP_KEY next to the hash used for lookups (docs/13-odluke.md #18).
        Schema::table('appointments', function (Blueprint $table) {
            $table->text('manage_token_encrypted')->nullable()->after('manage_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('manage_token_encrypted');
        });
        Schema::dropIfExists('mail_logs');
        Schema::dropIfExists('sent_reminders');
        Schema::dropIfExists('email_templates');
    }
};
