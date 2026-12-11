<?php

namespace Database\Seeders;

use App\Enums\MailEvent;
use App\Models\EmailTemplate;
use Illuminate\Database\Seeder;

/**
 * Default template for every mail event (docs/08-emailovi.md): two
 * reminders, 48 h (active) and 24 h (inactive). Idempotent — only missing
 * global templates are created, edited ones are left alone. Texts are a
 * draft for the client to approve (docs/13-odluke.md, open question 8).
 */
class EmailTemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach (self::templates() as $template) {
            EmailTemplate::withTrashed()->firstOrCreate(
                [
                    'event' => $template['event']->value,
                    'offset_minutes' => $template['offset_minutes'] ?? null,
                    'service_id' => null,
                    'location_id' => null,
                ],
                $template,
            );
        }
    }

    public const DETAILS = <<<'MD'
- **Kada:** {dan}, {datum} u {vrijeme}
- **Usluga:** {usluga} ({trajanje}), {lijecnik}
- **Gdje:** {lokacija}, {adresa} – [karta]({karta})

{upute_dolazak}

{sto_ponijeti}
MD;

    public const FOOTER = <<<'MD'
Ako trebate pomoć, nazovite nas na {telefon_lokacije}.

Lijep pozdrav,
{ustanova}
MD;

    /**
     * @return list<array<string, mixed>>
     */
    public static function templates(): array
    {
        $details = self::DETAILS;
        $footer = self::FOOTER;
        // Attendance must be confirmed: said plainly in every mail with the link (user request 11.12.2026.).
        $confirm = "{potvrda_dolaska}\n\n[Potvrda dolaska ili otkazivanje termina]({link_termin})";

        return [
            [
                'name' => 'Potvrda online rezervacije',
                'event' => MailEvent::Verification,
                'subject' => 'Potvrdite rezervaciju za {datum} u {vrijeme}',
                'body_markdown' => "Poštovani/a {ime},\n\nza rezervaciju termina kliknite na link:\n\n[Potvrđujem rezervaciju]({link_potvrda_rezervacije})\n\nTermin nije rezerviran dok ga ne potvrdite.\n\n{$details}\n\n{$footer}",
            ],
            [
                'name' => 'Termin rezerviran',
                'event' => MailEvent::Booked,
                'subject' => 'Termin {datum} u {vrijeme} – {ustanova}',
                'body_markdown' => "Poštovani/a {ime},\n\nvaš termin je rezerviran.\n\n{$details}\n\n{upute_usluge}\n\n{$confirm}\n\nTermin možete sami otkazati do {rok_otkazivanja}. Ako dolazak ne potvrdite, javit ćemo vam se telefonom.\n\n{$footer}",
            ],
            [
                'name' => 'Zakazana kontrola',
                'event' => MailEvent::FollowupBooked,
                'subject' => 'Kontrola {datum} u {vrijeme} – {ustanova}',
                'body_markdown' => "Poštovani/a {ime},\n\nzakazali smo vam kontrolu.\n\n{$details}\n\n{$confirm}\n\n{$footer}",
            ],
            [
                'name' => 'Podsjetnik 48 h',
                'event' => MailEvent::Reminder,
                'offset_minutes' => 48 * 60,
                'subject' => 'Podsjetnik: termin {datum} u {vrijeme}',
                'body_markdown' => "Poštovani/a {ime},\n\npodsjećamo vas na termin.\n\n{$confirm}\n\n{$details}\n\nAko ne možete doći, otkažite termin na istom linku (do {rok_otkazivanja}) ili nas nazovite.\n\n{$footer}",
            ],
            [
                'name' => 'Podsjetnik 24 h',
                'event' => MailEvent::Reminder,
                'offset_minutes' => 24 * 60,
                'is_active' => false,
                'subject' => 'Sutra: termin u {vrijeme}',
                'body_markdown' => "Poštovani/a {ime},\n\nsutra imate termin.\n\n{$confirm}\n\n{$details}\n\n{$footer}",
            ],
            [
                'name' => 'Ustanova otkazala termin',
                'event' => MailEvent::CancelledByClinic,
                'subject' => 'Otkazan termin {datum} u {vrijeme}',
                'body_markdown' => "Poštovani/a {ime},\n\nnažalost moramo otkazati vaš termin {datum} u {vrijeme} ({usluga}).\n\n{razlog_otkazivanja}\n\nJavit ćemo vam se za novi termin, a možete nas i nazvati na {telefon_lokacije}.\n\nIspričavamo se,\n{ustanova}",
            ],
            [
                'name' => 'Pacijent otkazao',
                'event' => MailEvent::CancelledByPatient,
                'subject' => 'Termin {datum} u {vrijeme} je otkazan',
                'body_markdown' => "Poštovani/a {ime},\n\nvaš termin {datum} u {vrijeme} ({usluga}) je otkazan.\n\nNovi termin možete rezervirati na našoj stranici ili na {telefon_lokacije}.\n\nLijep pozdrav,\n{ustanova}",
            ],
            [
                'name' => 'Termin premješten',
                'event' => MailEvent::Moved,
                'subject' => 'Novo vrijeme termina: {datum} u {vrijeme}',
                'body_markdown' => "Poštovani/a {ime},\n\nvaš termin je premješten. Novo vrijeme:\n\n{$details}\n\n{$confirm}\n\n{$footer}",
            ],
            [
                'name' => 'Ručna poruka: nazovite nas',
                'event' => MailEvent::Manual,
                'subject' => 'Termin {datum} u {vrijeme} – molimo nazovite nas',
                'body_markdown' => "Poštovani/a {ime},\n\nmolimo vas da nas nazovete na {telefon_lokacije} u vezi termina {datum} u {vrijeme}.\n\nLijep pozdrav,\n{ustanova}",
            ],
            [
                'name' => 'Nova online rezervacija',
                'event' => MailEvent::NewBookingStaff,
                'subject' => 'Nova rezervacija: {datum} u {vrijeme}',
                'body_markdown' => "Nova online rezervacija:\n\n**{dan}, {datum} u {vrijeme}** · {usluga} · {lokacija}\nPacijent: {ime} {prezime}",
            ],
            [
                'name' => 'Pacijent potvrdio dolazak',
                'event' => MailEvent::PatientConfirmedStaff,
                'is_active' => false,
                'subject' => 'Potvrđen dolazak: {datum} u {vrijeme}',
                'body_markdown' => "Pacijent {ime} {prezime} potvrdio je dolazak.\n\n**{dan}, {datum} u {vrijeme}** · {usluga} · {lokacija}",
            ],
            [
                'name' => 'Pacijent otkazao (djelatniku)',
                'event' => MailEvent::CancelledByPatientStaff,
                'subject' => 'Otkazan termin: {datum} u {vrijeme}',
                'body_markdown' => "Pacijent {ime} {prezime} otkazao je termin.\n\n**{dan}, {datum} u {vrijeme}** · {usluga} · {lokacija}",
            ],
            [
                'name' => 'Dnevni raspored',
                'event' => MailEvent::DailyAgenda,
                'subject' => 'Raspored za {datum}',
                'body_markdown' => "Vaši termini za {datum}:\n\n{agenda}",
            ],
        ];
    }
}
