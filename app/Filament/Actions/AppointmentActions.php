<?php

namespace App\Filament\Actions;

use App\Actions\Appointments\CancelAppointment;
use App\Actions\Appointments\ChangeAppointmentEnd;
use App\Actions\Appointments\MoveAppointment;
use App\Actions\Appointments\NotifyStaffOfAppointmentChange;
use App\Enums\Actor;
use App\Enums\AppointmentStatus;
use App\Enums\MailEvent;
use App\Enums\MailStatus;
use App\Exceptions\InvalidStatusTransition;
use App\Exceptions\SlotTakenException;
use App\Filament\Forms\TimeSelect;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Support\Tags;
use App\Models\Appointment;
use App\Models\EmailTemplate;
use App\Models\Location;
use App\Models\Tag;
use App\Models\User;
use App\Services\Availability\AvailabilityService;
use App\Services\Mail\AppointmentMailer;
use App\Support\LocalDateTime;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Actions on an appointment, shared by the table, the detail page, the
 * calendar and "Moj dan" (docs/06-admin.md → Akcije na terminu). Only
 * actions allowed for the current status are visible (docs/09-statusi.md).
 */
final class AppointmentActions
{
    /**
     * Everything for one appointment, for record action groups.
     *
     * @return list<Action>
     */
    public static function all(): array
    {
        return [
            self::verify(),
            self::confirm(),
            self::arrived(),
            self::completed(),
            self::noShow(),
            self::undoVisit(),
            self::move(),
            self::changeEnd(),
            self::changeUser(),
            self::cancel(),
            self::restore(),
            self::followup(),
            self::sendMail(),
            self::tags(),
        ];
    }

    public static function group(): ActionGroup
    {
        return ActionGroup::make(self::all())
            ->label('Akcije')
            ->icon(Heroicon::OutlinedEllipsisVertical);
    }

    /** Quick buttons for today's list. */
    public static function quick(): array
    {
        return [self::arrived(), self::completed(), self::noShow(), self::undoVisit()];
    }

    public static function confirm(): Action
    {
        return self::status('confirm', AppointmentStatus::PatientConfirmed, 'Potvrdio dolazak', Heroicon::OutlinedHandThumbUp, 'primary');
    }

    public static function arrived(): Action
    {
        return self::status('arrived', AppointmentStatus::Arrived, 'Došao', Heroicon::OutlinedUserPlus, 'success');
    }

    public static function completed(): Action
    {
        return self::status('completed', AppointmentStatus::Completed, 'Završen', Heroicon::OutlinedCheckCircle, 'success');
    }

    public static function noShow(): Action
    {
        return self::status('noShow', AppointmentStatus::NoShow, 'Nije došao', Heroicon::OutlinedUserMinus, 'danger')
            ->requiresConfirmation()
            ->modalHeading('Pacijent nije došao?');
    }

    /**
     * "Vrati na …": Došao / Završen / Nije došao pressed by mistake (user
     * request 06.12.2026.). Back to the state before the visit.
     */
    public static function undoVisit(): Action
    {
        $undoable = [AppointmentStatus::Arrived, AppointmentStatus::Completed, AppointmentStatus::NoShow];

        return Action::make('undoVisit')
            ->label(fn (Appointment $record) => 'Vrati na „'.$record->statusBeforeVisit()->getLabel().'”')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Appointment $record) => in_array($record->status, $undoable, true))
            ->requiresConfirmation()
            ->modalHeading(fn (Appointment $record) => 'Poništiti „'.$record->status->getLabel().'”?')
            ->modalDescription(fn (Appointment $record) => 'Termin se vraća na „'.$record->statusBeforeVisit()->getLabel().'”, kao prije dolaska; brišu se vrijeme dolaska i završetka. Pacijent ne dobiva mail.')
            ->modalSubmitActionLabel('Vrati')
            ->modalCancelActionLabel('Odustani')
            ->action(fn (Appointment $record) => self::run(
                fn () => $record->undoVisitStatus(),
                'Status: '.$record->statusBeforeVisit()->getLabel().'.',
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label('Otkaži')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Appointment $record) => $record->status->canTransitionTo(AppointmentStatus::Cancelled, Actor::Clinic))
            ->modalHeading('Otkaži termin')
            ->modalSubmitActionLabel('Otkaži termin')
            ->modalCancelActionLabel('Odustani')
            ->schema([
                Textarea::make('reason')
                    ->tip('Kratko objašnjenje za pacijenta, ide u mail o otkazivanju. Primjer: Bolest djelatnika, javit ćemo vam novi termin.')
                    ->label('Razlog')
                    ->helperText('Vidljiv pacijentu u mailu o otkazivanju.')
                    ->maxLength(255),
                Toggle::make('notify_patient')
                    ->tip('Pacijent dobiva mail o promjeni. Primjer: isključi ako ste već razgovarali telefonom.')
                    ->label('Obavijesti pacijenta')
                    ->default(fn (Appointment $record) => filled($record->patient?->email))
                    ->disabled(fn (Appointment $record) => blank($record->patient?->email)),
            ])
            ->action(function (Appointment $record, array $data) {
                self::run(fn () => app(CancelAppointment::class)(
                    $record,
                    Actor::Clinic,
                    $data['reason'] ?? null,
                    (bool) ($data['notify_patient'] ?? false),
                ), 'Termin je otkazan.');
            });
    }

    /**
     * Online booking confirmed by staff instead of the mail link, e.g. by
     * phone for patients who don't manage the mail; also after the link
     * expired (docs/09-statusi.md). A slot taken meanwhile needs the checkbox.
     */
    public static function verify(): Action
    {
        return Action::make('verify')
            ->label('Potvrdi rezervaciju')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('primary')
            ->visible(fn (Appointment $record) => in_array($record->status, [AppointmentStatus::PendingVerification, AppointmentStatus::Expired], true))
            ->modalHeading('Potvrdi rezervaciju')
            ->modalDescription(fn (Appointment $record) => $record->status === AppointmentStatus::Expired
                ? 'Pacijent nije na vrijeme kliknuo link iz maila. Ako je rezervaciju potvrdio drugim putem (npr. telefonom), termin postaje "Rezerviran".'
                : 'Umjesto klika na link iz maila, npr. kad je pacijent potvrdio telefonom. Termin postaje "Rezerviran".')
            ->modalSubmitActionLabel('Potvrdi')
            ->modalCancelActionLabel('Odustani')
            ->schema(fn (Appointment $record) => [
                ...(self::slotIsFree($record, $record->starts_at, $record->user_id, $record->location_id) ? [] : [
                    Callout::make('Vrijeme je u međuvremenu zauzeto ili izvan rasporeda.')->warning(),
                    Checkbox::make('force')->label('Svjesno potvrđujem izvan rasporeda')->accepted()
                        ->tip('Potvrda da termin ostaje iako je vrijeme u međuvremenu zauzeto ili izvan rasporeda; označi se kao izvan pravila.'),
                ]),
                Toggle::make('notify_patient')
                    ->tip('Pacijent dobiva mail s potvrdom termina i linkom za otkazivanje. Primjer: isključi ako ne koristi mail.')
                    ->label('Pošalji pacijentu mail s potvrdom')
                    ->default(fn () => filled($record->patient?->email))
                    ->disabled(fn () => blank($record->patient?->email)),
            ])
            ->action(function (Appointment $record, array $data) {
                self::run(fn () => $record->transitionTo(AppointmentStatus::Booked, Actor::Clinic, [
                    'force' => (bool) ($data['force'] ?? false),
                    'notify_patient' => (bool) ($data['notify_patient'] ?? false),
                    'confirmed_by' => auth()->id(),
                ]), 'Rezervacija je potvrđena.');
            });
    }

    /**
     * Back from cancelled to booked; a slot taken meanwhile needs the
     * checkbox (outside_policy).
     */
    public static function restore(): Action
    {
        return Action::make('restore')
            ->label('Vrati termin')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Appointment $record) => $record->status === AppointmentStatus::Cancelled)
            ->modalHeading('Vrati otkazani termin')
            ->modalSubmitActionLabel('Vrati')
            ->schema(fn (Appointment $record) => self::slotIsFree($record, $record->starts_at, $record->user_id, $record->location_id) ? [] : [
                Callout::make('Vrijeme je u međuvremenu zauzeto ili izvan rasporeda.')->warning(),
                Checkbox::make('force')->label('Svjesno vraćam izvan rasporeda')->accepted()
                    ->tip('Potvrda da se termin vraća iako je vrijeme u međuvremenu zauzeto ili izvan rasporeda.'),
            ])
            ->action(function (Appointment $record, array $data) {
                self::run(fn () => $record->transitionTo(AppointmentStatus::Booked, Actor::Clinic, [
                    'force' => (bool) ($data['force'] ?? false),
                ]), 'Termin je vraćen.');
            });
    }

    /**
     * New date/time (and optionally user/location). Arguments `start`
     * (ISO, any timezone), `user_id` and `location_id` prefill it — the calendar uses them
     * after drag & drop.
     */
    public static function move(): Action
    {
        return Action::make('move')
            ->label('Premjesti')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('warning')
            ->visible(fn (Appointment $record) => in_array($record->status, [AppointmentStatus::Booked, AppointmentStatus::PatientConfirmed], true))
            ->modalHeading('Premjesti termin')
            ->modalSubmitActionLabel('Premjesti')
            ->fillForm(function (Appointment $record, array $arguments) {
                $start = isset($arguments['start'])
                    ? CarbonImmutable::parse($arguments['start'])
                    : $record->starts_at;
                $local = $start->setTimezone(config('booking.timezone'));
                $userId = $arguments['user_id'] ?? $record->user_id;
                $dropped = isset($arguments['start']) || isset($arguments['user_id']);

                return [
                    'date' => $local->toDateString(),
                    'time' => $local->format('H:i'),
                    'user_id' => $userId,
                    // Drag & drop: the location where that person works at the new
                    // time (Marica's Runjaninova → Ivica's Siget), user request 05.12.2026.
                    // Dropped into a location column (Kalendar – lokacije): that location.
                    'location_id' => $arguments['location_id']
                        ?? ($dropped ? self::workingLocationId($record, (int) $userId, $start) : null)
                        ?? $record->location_id,
                    'notify_patient' => filled($record->patient?->email),
                ];
            })
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('date')->label('Datum')->required()->live()
                        ->tip('Novi dan termina. Primjer: 02.03.2027.')
                        ->afterStateUpdated(fn (Get $get, Set $set, Appointment $record) => self::followWorkingLocation($get, $set, $record)),
                    TimeSelect::make('time')->label('Početak')->required()->live()
                        ->tip('Novi početak, 24-satno: odaberi s popisa ili upiši, npr. 10:3. Primjer: 10:30.')
                        ->afterStateUpdated(fn (Get $get, Set $set, Appointment $record) => self::followWorkingLocation($get, $set, $record)),
                    Select::make('user_id')
                        ->tip('Djelatnik nakon premještanja. Primjer: Ivo umjesto Ane.')
                        ->label('Djelatnik')
                        ->options(fn (Appointment $record) => User::query()->where('is_active', true)
                            ->whereHas('services', fn (Builder $q) => $q->whereKey($record->service_id))
                            ->orderBy('name')->pluck('name', 'id'))
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn (Get $get, Set $set, Appointment $record) => self::followWorkingLocation($get, $set, $record)),
                    Select::make('location_id')
                        ->tip('Lokacija nakon premještanja; sama se postavi na lokaciju na kojoj djelatnik tada radi. Primjer: Siget, kad Ivica popodne radi tamo.')
                        ->label('Lokacija')
                        ->options(fn (Appointment $record) => Location::query()
                            ->whereHas('services', fn (Builder $q) => $q->whereKey($record->service_id))
                            ->orderBy('sort')->pluck('name', 'id'))
                        ->required()
                        ->live(),
                ]),
                Callout::make('Izvan rasporeda')
                    ->warning()
                    ->description('Novo vrijeme je izvan radnog vremena djelatnika, preklapa se s drugim terminom ili je dosegnut dnevni limit usluge.')
                    ->visible(fn (Get $get, Appointment $record) => ! self::formSlotIsFree($get, $record)),
                Checkbox::make('force')
                    ->tip('Potvrda da termin namjerno ide izvan rasporeda ili preko drugog termina.')
                    ->label('Svjesno premještam izvan rasporeda')
                    ->accepted()
                    ->visible(fn (Get $get, Appointment $record) => ! self::formSlotIsFree($get, $record)),
                Toggle::make('notify_patient')
                    ->tip('Pacijent dobiva mail o promjeni. Primjer: isključi ako ste već razgovarali telefonom.')
                    ->label('Obavijesti pacijenta')
                    ->disabled(fn (Appointment $record) => blank($record->patient?->email)),
            ])
            ->action(function (Appointment $record, array $data) {
                self::run(fn () => app(MoveAppointment::class)(
                    $record,
                    self::localStart($data['date'], $data['time']),
                    User::query()->findOrFail($data['user_id']),
                    Location::query()->findOrFail($data['location_id']),
                    force: (bool) ($data['force'] ?? false),
                    notifyPatient: (bool) ($data['notify_patient'] ?? false),
                ), 'Termin je premješten.');
            });
    }

    /**
     * "Promijeni kraj": a shorter appointment frees the rest of the time,
     * e.g. a 90-minute consultation expected to take 40 (user request
     * 17.12.2026.). Argument `end` (ISO) prefills it — the calendar uses it
     * after the bottom edge of an event is dragged. No mail to the patient.
     */
    public static function changeEnd(): Action
    {
        return Action::make('changeEnd')
            ->label('Promijeni kraj')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->visible(fn (Appointment $record) => in_array($record->status, ChangeAppointmentEnd::CHANGEABLE, true))
            ->modalHeading('Promijeni kraj termina')
            ->modalDescription(fn (Appointment $record) => 'Početak ostaje '.self::local($record->starts_at).'. Kraći termin odmah oslobađa ostatak vremena za druge pacijente; pacijent ne dobiva mail.')
            ->modalSubmitActionLabel('Spremi')
            ->modalCancelActionLabel('Odustani')
            ->fillForm(fn (Appointment $record, array $arguments) => [
                'end' => self::local(isset($arguments['end']) ? CarbonImmutable::parse($arguments['end']) : $record->ends_at),
            ])
            ->schema([
                TimeSelect::make('end')
                    ->tip('Kad će termin završiti, 24-satno; početak se ne mijenja. Primjer: 09:40 za 40 minuta umjesto 90.')
                    ->label('Kraj')
                    ->required()
                    ->live()
                    ->helperText(fn (Get $get, Appointment $record) => self::durationHint($get('end'), $record))
                    ->rule(fn (Appointment $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        if (! ChangeAppointmentEnd::isValidEnd($record->starts_at, self::endOn($record, (string) $value))) {
                            $fail('Kraj mora biti nakon početka ('.self::local($record->starts_at).'), isti dan.');
                        }
                    }),
                Callout::make('Produženje izvan rasporeda')
                    ->warning()
                    ->description('Duži termin prelazi radno vrijeme djelatnika ili se preklapa s drugim terminom.')
                    ->visible(fn (Get $get, Appointment $record) => self::endNeedsForce($get('end'), $record)),
                Checkbox::make('force')
                    ->tip('Potvrda da termin namjerno traje i preko rasporeda ili drugog termina; označi se kao izvan pravila.')
                    ->label('Svjesno produžujem izvan rasporeda')
                    ->accepted()
                    ->visible(fn (Get $get, Appointment $record) => self::endNeedsForce($get('end'), $record)),
            ])
            ->action(function (Appointment $record, array $data) {
                self::run(fn () => app(ChangeAppointmentEnd::class)(
                    $record,
                    self::endOn($record, $data['end']),
                    force: (bool) ($data['force'] ?? false),
                ), 'Kraj termina: '.substr((string) $data['end'], 0, 5).'.');
            });
    }

    /** "H:i" in the booking timezone. */
    private static function local(CarbonImmutable $time): string
    {
        return $time->setTimezone(config('booking.timezone'))->format('H:i');
    }

    /** A wall-clock end ("H:i") on the appointment's local day. */
    private static function endOn(Appointment $record, string $time): CarbonImmutable
    {
        return LocalDateTime::combine($record->starts_at->setTimezone(config('booking.timezone'))->toDateString(), $time);
    }

    private static function durationHint(mixed $end, Appointment $record): ?string
    {
        if (blank($end)) {
            return null;
        }

        $minutes = (int) round(($record->starts_at->diffInSeconds(self::endOn($record, (string) $end), false)) / 60);
        $default = $record->service?->duration_minutes;

        return $minutes > 0 ? "Trajanje {$minutes} min".($default ? " (usluga {$default} min)" : '').'.' : null;
    }

    /** Longer than now and not free → warning + checkbox; shortening never needs it. */
    private static function endNeedsForce(mixed $end, Appointment $record): bool
    {
        if (blank($end)) {
            return false;
        }

        $newEnd = self::endOn($record, (string) $end);

        if ($newEnd->lte($record->ends_at) || ! ChangeAppointmentEnd::isValidEnd($record->starts_at, $newEnd)) {
            return false;
        }

        return ! self::slotIsFree($record, $record->starts_at, (int) $record->user_id, (int) $record->location_id, (int) $record->starts_at->diffInMinutes($newEnd));
    }

    /** "Zakaži kontrolu": the booking form, prefilled from this appointment. */
    public static function followup(): Action
    {
        return Action::make('followup')
            ->label('Zakaži kontrolu')
            ->icon(Heroicon::OutlinedCalendarDays)
            ->color('gray')
            ->url(fn (Appointment $record) => AppointmentResource::getUrl('create', ['followup' => $record->id]));
    }

    /** "Pošalji mail iz ručnog predloška" (event `manual`). */
    public static function sendMail(): Action
    {
        return Action::make('sendMail')
            ->label('Pošalji mail')
            ->icon(Heroicon::OutlinedEnvelope)
            ->color('gray')
            ->visible(fn (Appointment $record) => filled($record->patient?->email) && ! $record->patient?->isAnonymized())
            ->modalHeading('Pošalji mail pacijentu')
            ->modalSubmitActionLabel('Pošalji')
            ->schema([
                Select::make('template_id')
                    ->label('Predložak')
                    ->tip('Ručni predlošci uređuju se u Postavke → Predlošci mailova (vrsta "Ručno slanje iz termina"). Primjer: Molimo nazovite nas.')
                    ->options(fn () => EmailTemplate::query()
                        ->where('event', MailEvent::Manual->value)
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->required(),
            ])
            ->action(function (Appointment $record, array $data) {
                $template = EmailTemplate::query()->where('event', MailEvent::Manual->value)->findOrFail($data['template_id']);
                $log = app(AppointmentMailer::class)->toPatient(MailEvent::Manual, $record, template: $template);

                Notification::make()
                    ->title($log->status === MailStatus::Queued ? 'Mail je poslan.' : 'Mail nije poslan.')
                    ->status($log->status === MailStatus::Queued ? 'success' : 'warning')
                    ->body($log->error)
                    ->send();
            });
    }

    public static function tags(): Action
    {
        return Action::make('tags')
            ->label('Tagovi')
            ->icon(Heroicon::OutlinedTag)
            ->color('gray')
            ->modalHeading('Tagovi termina')
            ->fillForm(fn (Appointment $record) => ['tags' => Tags::names($record, Tag::TYPE_APPOINTMENT)])
            ->schema([Tags::input(Tag::TYPE_APPOINTMENT)])
            ->action(function (Appointment $record, array $data) {
                $record->syncTagsWithType($data['tags'] ?? [], Tag::TYPE_APPOINTMENT);

                Notification::make()->success()->title('Tagovi su spremljeni.')->send();
            });
    }

    /**
     * Bulk status change; appointments where the change is not allowed are
     * skipped and counted.
     */
    /**
     * Other staff member, same time and location (MoveAppointment).
     */
    public static function changeUser(): Action
    {
        return Action::make('changeUser')
            ->label('Promijeni djelatnika')
            ->icon(Heroicon::OutlinedUserCircle)
            ->color('warning')
            ->visible(fn (Appointment $record) => in_array($record->status, [AppointmentStatus::Booked, AppointmentStatus::PatientConfirmed], true))
            ->modalHeading('Promijeni djelatnika')
            ->modalDescription(fn (Appointment $record) => 'Isto vrijeme i lokacija: '.$record->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i').', '.$record->location?->name.'.')
            ->modalSubmitActionLabel('Promijeni')
            ->fillForm(fn (Appointment $record) => ['user_id' => null, 'notify_patient' => false])
            ->schema([
                Select::make('user_id')
                    ->tip('Tko preuzima termin; uz ime piše je li u to vrijeme slobodan. Primjer: Ivo umjesto Ane.')
                    ->label('Novi djelatnik')
                    ->options(fn (Appointment $record) => User::query()->where('is_active', true)
                        ->whereKeyNot($record->user_id)
                        ->whereHas('services', fn (Builder $q) => $q->whereKey($record->service_id))
                        ->orderBy('name')
                        ->get()
                        ->mapWithKeys(fn (User $user) => [$user->id => $user->name.(self::slotIsFree($record, $record->starts_at, $user->id, $record->location_id) ? ' — slobodan' : ' — zauzet ili ne radi')]))
                    ->required()
                    ->live(),
                Callout::make('Djelatnik u to vrijeme nije slobodan')
                    ->warning()
                    ->description('Termin je izvan njegovog radnog vremena, preklapa se s drugim terminom ili bi prešao dnevni limit usluge.')
                    ->visible(fn (Get $get, Appointment $record) => filled($get('user_id')) && ! self::slotIsFree($record, $record->starts_at, (int) $get('user_id'), $record->location_id)),
                Checkbox::make('force')
                    ->tip('Potvrda da termin namjerno ide djelatniku koji tada nije slobodan.')
                    ->label('Svjesno dodjeljujem izvan rasporeda')
                    ->accepted()
                    ->visible(fn (Get $get, Appointment $record) => filled($get('user_id')) && ! self::slotIsFree($record, $record->starts_at, (int) $get('user_id'), $record->location_id)),
                Toggle::make('notify_patient')
                    ->tip('Pacijent dobiva mail o promjeni termina (s novim djelatnikom). Primjer: obično isključeno, vrijeme se ne mijenja.')
                    ->label('Obavijesti pacijenta')
                    ->disabled(fn (Appointment $record) => blank($record->patient?->email)),
            ])
            ->action(function (Appointment $record, array $data) {
                self::run(fn () => app(MoveAppointment::class)(
                    $record,
                    $record->starts_at,
                    User::query()->findOrFail($data['user_id']),
                    $record->location,
                    force: (bool) ($data['force'] ?? false),
                    notifyPatient: (bool) ($data['notify_patient'] ?? false),
                ), 'Djelatnik je promijenjen.');
            });
    }

    /**
     * Many appointments to one staff member (e.g. someone is ill). Same time
     * and location; ones that cannot be moved are skipped and reported.
     */
    public static function bulkChangeUser(): BulkAction
    {
        return BulkAction::make('bulkChangeUser')
            ->label('Promijeni djelatnika')
            ->icon(Heroicon::OutlinedUserCircle)
            ->schema([
                Select::make('user_id')
                    ->tip('Tko preuzima odabrane termine (isto vrijeme i lokacija). Primjer: Ivo preuzima Anine termine dok je bolesna.')
                    ->label('Novi djelatnik')
                    ->options(fn () => User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->required(),
                Checkbox::make('force')
                    ->tip('Termin ide djelatniku i kad tada nije u rasporedu ili ima drugi termin. Primjer: isključeno, pa se takvi preskaču.')
                    ->label('Svjesno dodjeljujem i izvan rasporeda'),
            ])
            ->action(function (Collection $records, array $data) {
                $user = User::query()->findOrFail($data['user_id']);
                $records->loadMissing(['location', 'service']);
                $records->loadMissing('user');
                $done = 0;
                $skipped = [];
                $moves = collect();

                foreach ($records->sortBy('starts_at') as $record) {
                    try {
                        if ($record->user_id !== $user->id) {
                            if (! $record->service?->users()->whereKey($user->id)->exists()) {
                                throw new SlotTakenException;
                            }

                            $previous = $record->user;
                            app(MoveAppointment::class)($record, $record->starts_at, $user, $record->location, force: (bool) ($data['force'] ?? false), notifyStaff: false);
                            $moves->push([$record, $previous]);
                        }
                        $done++;
                    } catch (SlotTakenException|InvalidStatusTransition) {
                        $skipped[] = $record->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i');
                    }
                }

                if ($moves->isNotEmpty()) {
                    app(NotifyStaffOfAppointmentChange::class)->bulkReassigned($moves, $user, auth()->user());
                }

                Notification::make()
                    ->title("Prebačeno na {$user->name}: {$done}")
                    ->body($skipped ? 'Preskočeno (ne radi tu uslugu, zauzet, izvan rasporeda ili status ne dopušta): '.implode(', ', $skipped) : null)
                    ->status($skipped ? 'warning' : 'success')
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function bulkStatus(): BulkAction
    {
        $targets = [AppointmentStatus::PatientConfirmed, AppointmentStatus::Arrived, AppointmentStatus::Completed, AppointmentStatus::NoShow];

        return BulkAction::make('bulkStatus')
            ->label('Promijeni status')
            ->icon(Heroicon::OutlinedArrowPath)
            ->schema([
                Select::make('status')
                    ->tip('Status koji se postavlja svim odabranim terminima; nedozvoljeni se preskaču. Primjer: Završen za cijelo jutro.')
                    ->label('Novi status')
                    ->options(collect($targets)->mapWithKeys(fn (AppointmentStatus $s) => [$s->value => $s->getLabel()]))
                    ->required(),
            ])
            ->action(function (Collection $records, array $data) {
                $to = AppointmentStatus::from($data['status']);
                $done = 0;

                foreach ($records as $record) {
                    try {
                        $record->transitionTo($to, Actor::Clinic);
                        $done++;
                    } catch (InvalidStatusTransition) {
                        // not allowed for this one (status or time) — skipped
                    }
                }

                $skipped = $records->count() - $done;

                Notification::make()
                    ->title("Promijenjeno: {$done}".($skipped ? ", preskočeno: {$skipped}" : ''))
                    ->body($skipped ? 'Preskočeni su termini kojima taj status nije dozvoljen.' : null)
                    ->status($skipped ? 'warning' : 'success')
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Cancel many at once, e.g. the appointments of a sick staff member
     * nobody can take over ("Riješi termine" from a closure). Not allowed
     * ones (already past, cancelled…) are skipped and counted.
     */
    public static function bulkCancel(): BulkAction
    {
        return BulkAction::make('bulkCancel')
            ->label('Otkaži')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->modalHeading('Otkaži odabrane termine')
            ->modalDescription('Termini se otkazuju i oslobađaju vrijeme. Pacijenti s mailom dobiju obavijest o otkazivanju s razlogom.')
            ->modalSubmitActionLabel('Otkaži termine')
            ->modalCancelActionLabel('Odustani')
            ->schema([
                Textarea::make('reason')
                    ->tip('Kratko objašnjenje za pacijente, ide u mail o otkazivanju. Primjer: Bolest djelatnika, javit ćemo vam novi termin.')
                    ->label('Razlog')
                    ->helperText('Vidljiv pacijentima u mailu o otkazivanju.')
                    ->maxLength(255),
                Toggle::make('notify_patient')
                    ->tip('Pacijenti s mailom dobiju obavijest; bez maila se preskaču (nazovite ih). Primjer: isključi ako ste ih već sve nazvali.')
                    ->label('Obavijesti pacijente mailom')
                    ->default(true),
            ])
            ->action(function (Collection $records, array $data) {
                $done = 0;

                foreach ($records as $record) {
                    try {
                        app(CancelAppointment::class)($record, Actor::Clinic, $data['reason'] ?? null, (bool) ($data['notify_patient'] ?? false));
                        $done++;
                    } catch (InvalidStatusTransition) {
                        // not cancellable (e.g. already past or cancelled) — skipped
                    }
                }

                $skipped = $records->count() - $done;

                Notification::make()
                    ->title("Otkazano: {$done}".($skipped ? ", preskočeno: {$skipped}" : ''))
                    ->body($skipped ? 'Preskočeni su termini koji se više ne mogu otkazati.' : null)
                    ->status($skipped ? 'warning' : 'success')
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    public static function bulkTag(): BulkAction
    {
        return BulkAction::make('bulkTag')
            ->label('Dodaj tag')
            ->icon(Heroicon::OutlinedTag)
            ->schema([Tags::input(Tag::TYPE_APPOINTMENT)->required()])
            ->action(function (Collection $records, array $data) {
                $records->each(fn (Appointment $a) => $a->attachTags($data['tags'], Tag::TYPE_APPOINTMENT));

                Notification::make()->success()->title('Tag je dodan.')->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    private static function status(string $name, AppointmentStatus $to, string $label, Heroicon $icon, string $color): Action
    {
        return Action::make($name)
            ->label($label)
            ->icon($icon)
            ->color($color)
            ->visible(fn (Appointment $record) => $record->status->canTransitionTo($to, Actor::Clinic)
                && ($to !== AppointmentStatus::NoShow || $record->starts_at->isPast()))
            ->action(fn (Appointment $record) => self::run(
                fn () => $record->transitionTo($to, Actor::Clinic),
                "Status: {$to->getLabel()}.",
            ));
    }

    /**
     * Runs a domain action and turns domain errors into notifications.
     *
     * @throws Halt
     */
    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (SlotTakenException) {
            Notification::make()->danger()->title('Vrijeme je zauzeto ili izvan rasporeda.')
                ->body('Označi kućicu za unos izvan rasporeda ako ga ipak želiš.')->send();

            throw new Halt;
        } catch (InvalidStatusTransition) {
            Notification::make()->danger()->title('Ta promjena nije moguća za trenutni status termina.')->send();

            throw new Halt;
        }

        Notification::make()->success()->title($success)->send();
    }

    private static function localStart(string $date, string $time): CarbonImmutable
    {
        return LocalDateTime::combine($date, $time);
    }

    /**
     * Location where the staff member works (schedule + extra hours −
     * closures) when the appointment would start, among the locations that
     * offer its service; null when they don't work then.
     */
    private static function workingLocationId(Appointment $record, int $userId, CarbonImmutable $start): ?int
    {
        $users = User::query()->whereKey($userId)->get();
        $date = $start->setTimezone(config('booking.timezone'))->toDateString();
        $offering = array_map('intval', $record->service?->locations()->pluck('locations.id')->all() ?? []);

        foreach (app(AvailabilityService::class)->workingHours($users, $date, $date) as $hours) {
            if ($start->gte($hours['start']) && $start->lt($hours['end']) && in_array($hours['location']->id, $offering, true)) {
                return $hours['location']->id;
            }
        }

        return null;
    }

    /** Staff, date or time changed in the move modal: the location follows the schedule. */
    private static function followWorkingLocation(Get $get, Set $set, Appointment $record): void
    {
        if (blank($get('date')) || blank($get('time')) || blank($get('user_id'))) {
            return;
        }

        $locationId = self::workingLocationId($record, (int) $get('user_id'), self::localStart($get('date'), $get('time')));

        if ($locationId !== null) {
            $set('location_id', $locationId);
        }
    }

    private static function formSlotIsFree(Get $get, Appointment $record): bool
    {
        if (blank($get('date')) || blank($get('time')) || blank($get('user_id')) || blank($get('location_id'))) {
            return true;
        }

        return self::slotIsFree($record, self::localStart($get('date'), $get('time')), (int) $get('user_id'), (int) $get('location_id'));
    }

    /** Free for the appointment's own length (or $durationMinutes), itself not counted. */
    private static function slotIsFree(Appointment $record, CarbonImmutable $start, int $userId, int $locationId, ?int $durationMinutes = null): bool
    {
        return once(function () use ($record, $start, $userId, $locationId, $durationMinutes) {
            $user = User::query()->find($userId);
            $location = Location::query()->find($locationId);

            return $user && $location && app(AvailabilityService::class)->isSlotFree(
                $user,
                $location,
                $record->service,
                $start,
                enforcePolicy: false,
                ignoreAppointmentId: $record->id,
                durationMinutes: $durationMinutes ?? $record->durationMinutes(),
            );
        });
    }
}
