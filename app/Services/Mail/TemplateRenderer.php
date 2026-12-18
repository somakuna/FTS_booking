<?php

namespace App\Services\Mail;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Service;
use App\Services\Availability\BookingPolicy;
use App\Settings\ClinicSettings;
use App\Support\CroatianDate;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Support\HtmlString;

/**
 * The only way to render a mail template (CLAUDE.md rule 8,
 * docs/08-emailovi.md → Renderiranje): values are escaped (HTML + markdown),
 * replaced with strtr() and the markdown is converted to HTML. The
 * template text is never compiled as Blade.
 */
final class TemplateRenderer
{
    /** Variable => description for the editor. */
    public const VARIABLES = [
        'ime' => 'Ime pacijenta',
        'prezime' => 'Prezime pacijenta',
        'datum' => 'Datum termina (01.03.2027.)',
        'vrijeme' => 'Početak termina (09:30)',
        'dan' => 'Dan u tjednu (ponedjeljak)',
        'usluga' => 'Naziv usluge',
        'trajanje' => 'Trajanje (45 min)',
        'upute_usluge' => 'Upute pacijentu iz usluge',
        'lokacija' => 'Naziv lokacije',
        'adresa' => 'Adresa lokacije',
        'karta' => 'Poveznica na kartu',
        'upute_dolazak' => 'Kako doći (lokacija)',
        'sto_ponijeti' => 'Što ponijeti (lokacija)',
        'telefon_lokacije' => 'Telefon lokacije',
        'lijecnik' => 'Djelatnik',
        'link_potvrda_rezervacije' => 'Link za potvrdu online rezervacije (samo mail "Potvrda online rezervacije")',
        'link_termin' => 'Link za potvrdu dolaska i otkazivanje',
        'rok_otkazivanja' => 'Do kada pacijent može sam otkazati (01.03.2027. 09:30)',
        'potvrda_dolaska' => 'Istaknuta rečenica o potvrdi dolaska: "potvrdite", "moći ćete od …" ili "već ste potvrdili"',
        'razlog_otkazivanja' => 'Razlog otkazivanja (kad otkazuje ustanova)',
        'ustanova' => 'Naziv ustanove',
        'telefon_ustanove' => 'Telefon ustanove',
        'agenda' => 'Tablica termina (samo dnevni raspored)',
    ];

    /** Subjects never contain patient data (CLAUDE.md rule 7). */
    public const SUBJECT_VARIABLES = ['datum', 'vrijeme', 'dan', 'ustanova'];

    /** Built by our code from escaped values: inserted as markdown. */
    private const RAW_VARIABLES = ['agenda', 'potvrda_dolaska'];

    public function __construct(private ClinicSettings $clinic) {}

    /**
     * Values for an appointment (plain text, not yet escaped).
     *
     * @param  array<string, string|null>  $extra  e.g. link_potvrda_rezervacije
     * @return array<string, string>
     */
    public function variablesFor(?Appointment $appointment, array $extra = []): array
    {
        $vars = [
            'ustanova' => (string) $this->clinic->name,
            'telefon_ustanove' => (string) $this->clinic->phone,
        ];

        if ($appointment) {
            $tz = config('booking.timezone');
            $start = $appointment->starts_at->setTimezone($tz);
            $patient = $appointment->patient;
            $location = $appointment->location;
            $service = $appointment->service;

            $vars += [
                'ime' => (string) $patient?->first_name,
                'prezime' => (string) $patient?->last_name,
                'datum' => $start->format('d.m.Y.'),
                'vrijeme' => $start->format('H:i'),
                'dan' => CroatianDate::dayName($start),
                'usluga' => (string) $service?->name,
                // The appointment's own length (also one set by hand), else the service's.
                'trajanje' => $appointment->starts_at && $appointment->ends_at
                    ? $appointment->durationMinutes().' min'
                    : ($service ? $service->duration_minutes.' min' : ''),
                'upute_usluge' => (string) $service?->patient_instructions,
                'lokacija' => (string) $location?->name,
                'adresa' => (string) $location?->address,
                'karta' => (string) $location?->map_url,
                'upute_dolazak' => (string) $location?->arrival_instructions,
                'sto_ponijeti' => (string) $location?->what_to_bring,
                'telefon_lokacije' => (string) ($location?->phone ?: $this->clinic->phone),
                'lijecnik' => (string) $appointment->user?->name,
                'link_termin' => (string) $appointment->manageUrl(),
                'rok_otkazivanja' => $service
                    ? $start->subHours(BookingPolicy::for($service)->minCancelNotice())->format('d.m.Y. H:i')
                    : '',
                'razlog_otkazivanja' => (string) $appointment->cancellation_reason,
                'potvrda_dolaska' => $service ? $this->confirmSentence($appointment, $service) : '',
            ];
        }

        return array_map(fn ($v) => (string) $v, $extra) + $vars;
    }

    /**
     * {potvrda_dolaska}, markdown built here (only a date, no user input):
     * already confirmed → thanks; window not open yet → from when, and that
     * a reminder follows; otherwise → confirm now (user request 11.12.2026.).
     */
    private function confirmSentence(Appointment $appointment, Service $service): string
    {
        if ($appointment->status === AppointmentStatus::PatientConfirmed) {
            return 'Dolazak ste već potvrdili, hvala.';
        }

        $opens = BookingPolicy::for($service)->confirmOpensAt($appointment->starts_at);

        if ($opens !== null && CarbonImmutable::now()->lt($opens)) {
            return '**Važno: dolazak trebate potvrditi.** To ćete moći od '
                .$opens->setTimezone(config('booking.timezone'))->format('d.m.Y. \u H:i')
                .' na linku ispod, a tada ćemo vam poslati i podsjetnik.';
        }

        return '**Važno: molimo potvrdite dolazak na linku ispod.**';
    }

    /**
     * @param  array<string, string>  $variables  plain values
     * @param  bool  $preview  unknown variables stay visible (the editor warns)
     */
    public function render(string $subject, string $markdown, array $variables, bool $preview = false): RenderedMail
    {
        $unknown = array_values(array_unique(array_merge(
            self::unknownIn($subject),
            self::unknownIn($markdown),
        )));

        $body = strtr($markdown, $this->replacements($variables, $unknown, $preview));
        // Raw HTML in a template is shown as text; javascript: links are dropped.
        $html = Markdown::converter(['html_input' => 'escape'])->convert($body)->getContent();

        return new RenderedMail(
            subject: $this->renderSubject($subject, $variables, $preview),
            html: view('mail.layout', [
                'body' => new HtmlString($html),
                'clinic' => $this->clinic,
            ])->render(),
            text: self::plainText($html),
            unknownVariables: $unknown,
        );
    }

    /**
     * Subject: plain text, only date/time/clinic; anything else is dropped.
     *
     * @param  array<string, string>  $variables
     */
    private function renderSubject(string $subject, array $variables, bool $preview): string
    {
        $map = [];

        foreach (self::SUBJECT_VARIABLES as $name) {
            $map['{'.$name.'}'] = $variables[$name] ?? '';
        }

        $subject = strtr($subject, $map);

        if (! $preview) {
            $subject = preg_replace('/\{[a-z_]+\}/', '', $subject);
        }

        return trim(preg_replace('/\s+/', ' ', $subject));
    }

    /**
     * @param  array<string, string>  $variables
     * @param  list<string>  $unknown
     * @return array<string, string>
     */
    private function replacements(array $variables, array $unknown, bool $preview): array
    {
        $map = [];

        foreach (array_keys(self::VARIABLES) as $name) {
            $value = $variables[$name] ?? '';
            $map['{'.$name.'}'] = in_array($name, self::RAW_VARIABLES, true) ? $value : self::withLineBreaks(self::escape($value));
        }

        if (! $preview) {
            foreach ($unknown as $name) {
                $map['{'.$name.'}'] = '';
            }
        }

        return $map;
    }

    /**
     * HTML first, then markdown control characters, so a value can neither
     * inject markup nor change the formatting.
     */
    public static function escape(string $value): string
    {
        $value = e($value, false);

        return preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~>])/', '\\\\$1', $value);
    }

    /**
     * Line breaks typed in a text (e.g. a location's "Što ponijeti") stay
     * line breaks, a blank line stays a new paragraph (user request
     * 14.12.2026.); leading spaces are dropped so a line never turns into code.
     */
    private static function withLineBreaks(string $escaped): string
    {
        $lines = array_map('trim', preg_split('/\R/', trim($escaped)));

        return implode("  \n", $lines);
    }

    /**
     * Plain-text part: links keep their address.
     */
    private static function plainText(string $html): string
    {
        $html = preg_replace_callback(
            '/<a\s[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/si',
            fn (array $m) => strip_tags($m[2]).': '.html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            $html,
        );

        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /**
     * @return list<string>
     */
    public static function unknownIn(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $m);

        return array_values(array_diff(array_unique($m[1]), array_keys(self::VARIABLES)));
    }
}
