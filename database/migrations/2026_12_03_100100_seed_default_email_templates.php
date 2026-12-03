<?php

use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Default mail templates come with `php artisan migrate` (like the settings),
 * so a fresh installation sends mails from day one.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EmailTemplateSeeder)->run();
    }

    public function down(): void
    {
        // Templates are data the client edits; nothing to undo.
    }
};
