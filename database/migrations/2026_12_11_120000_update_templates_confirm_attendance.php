<?php

use App\Models\EmailTemplate;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * User request 11.12.2026.: every mail with the appointment link says plainly
 * that attendance must be confirmed ({potvrda_dolaska}). Only templates still
 * holding the old default text are replaced; edited ones stay as they are
 * (the editor lists the new variable).
 */
return new class extends Migration
{
    public function up(): void
    {
        $details = EmailTemplateSeeder::DETAILS;
        $footer = EmailTemplateSeeder::FOOTER;

        // [name, old default body] of the previous seeder version.
        $old = [
            'Termin rezerviran' => "Poštovani/a {ime},\n\nvaš termin je rezerviran.\n\n{$details}\n\n{upute_usluge}\n\n[Potvrdite dolazak ili otkažite termin]({link_termin})\nTermin možete sami otkazati do {rok_otkazivanja}.\n\n{$footer}",
            'Zakazana kontrola' => "Poštovani/a {ime},\n\nzakazali smo vam kontrolu.\n\n{$details}\n\n[Potvrdite dolazak ili otkažite termin]({link_termin})\n\n{$footer}",
            'Podsjetnik 48 h' => "Poštovani/a {ime},\n\npodsjećamo vas na termin.\n\n{$details}\n\n[Potvrđujem dolazak / otkazujem]({link_termin})\nTermin možete sami otkazati do {rok_otkazivanja}.\n\n{$footer}",
            'Podsjetnik 24 h' => "Poštovani/a {ime},\n\nsutra imate termin.\n\n{$details}\n\n[Potvrđujem dolazak]({link_termin})\n\n{$footer}",
            'Termin premješten' => "Poštovani/a {ime},\n\nvaš termin je premješten. Novo vrijeme:\n\n{$details}\n\n[Potvrdite dolazak ili otkažite termin]({link_termin})\n\n{$footer}",
        ];

        $new = collect(EmailTemplateSeeder::templates())->keyBy('name');

        foreach ($old as $name => $body) {
            EmailTemplate::withTrashed()
                ->where('name', $name)
                ->whereNull('service_id')
                ->whereNull('location_id')
                ->get()
                ->filter(fn (EmailTemplate $t) => str_replace("\r\n", "\n", $t->body_markdown) === $body)
                ->each(fn (EmailTemplate $t) => $t->update(['body_markdown' => $new[$name]['body_markdown']]));
        }
    }

    public function down(): void
    {
        // Template texts are data the client edits; nothing to undo.
    }
};
