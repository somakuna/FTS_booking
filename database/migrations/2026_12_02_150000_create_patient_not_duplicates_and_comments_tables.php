<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pairs marked "not a duplicate" (patient_id < other_patient_id).
        Schema::create('patient_not_duplicates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('other_patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'other_patient_id']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->morphs('commentable');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body'); // encrypted (APP_KEY)
            $table->timestamps();
            $table->softDeletes();
        });

        // Tag colour (docs/06-admin.md → "boja taga u postavkama").
        Schema::table('tags', function (Blueprint $table) {
            $table->char('color', 7)->nullable()->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('color');
        });
        Schema::dropIfExists('comments');
        Schema::dropIfExists('patient_not_duplicates');
    }
};
