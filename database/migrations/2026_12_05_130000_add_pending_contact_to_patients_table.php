<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact given at an online booking that differs from the stored one
 * (docs/07-pacijenti.md → Drugačiji kontakt): kept aside, encrypted
 * (CipherSweet, no blind index), until staff take it over or drop it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->text('pending_email')->nullable()->after('phone');
            $table->text('pending_phone')->nullable()->after('pending_email');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['pending_email', 'pending_phone']);
        });
    }
};
