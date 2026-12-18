# 03 — Model podataka

Sve tablice imaju `id` i `timestamps`. (S) = `softDeletes`. (E) = šifrirano. Enumi su `VARCHAR`.
Lokalni datumi i vremena rasporeda (`date`, `time`) idu kroz castove `App\Casts\LocalDate` (`Y-m-d`, `CarbonImmutable` u ponoć po UTC-u — kalendarski datum; s vremenom ga kombiniraj preko `format('Y-m-d')` u `Europe/Zagreb`) i `LocalTime` (`H:i:s`).
Kolone s DB defaultom imaju isti default i u modelu (`$attributes`), da audit log ne bilježi lažne promjene.

## users (S)
| Kolona | Tip | Napomena |
|---|---|---|
| name, email, password | | standardno |
| color | char(7) | boja u kalendaru |
| is_active | bool | neaktivni se ne mogu prijaviti niti primati online termine |
| calendar_weekends | bool, default true | Profil → "Subote i nedjelje u kalendaru"; false = kalendari bez sub/ned (`hiddenDays`) |
| online_booking_enabled | bool default 1 | prekidač na razini korisnika |
| online_booking_paused_from / _until | date null | pauza; nakon `_until` se sama ukida |
| online_booking_message | text null | |
| notify_new_booking, notify_cancellation, notify_daily_agenda | bool | postavke obavijesti mailom; zadano `false` za novo osoblje (manje mailova) |
| calendar_feed_token_hash | char(64) null, unique | SHA-256 tokena za pretplatu na kalendar (`06-admin.md`) |
| calendar_feed_token_encrypted | text null | isti token šifriran (`encrypted`), da se link može ponovno prikazati |
| app_authentication_secret | text null (encrypted) | opcionalna Filament MFA |
| app_authentication_recovery_codes | text null (encrypted) | kodovi za oporavak MFA |

## locations (S)
name, slug (unique), address, map_url, phone, email null, arrival_instructions (text), what_to_bring (text), color, is_active, sort, + ista 4 `online_booking_*` polja kao kod `users`.

## services (S)
| Kolona | Tip | Napomena |
|---|---|---|
| name, slug, description | | `description` se vidi javno |
| duration_minutes | smallint | |
| buffer_before_minutes, buffer_after_minutes | smallint default 0 | |
| color, is_active, sort | | |
| online_booking_enabled | bool default 1 | 0 = samo ručni unos osoblja, nema je na javnoj stranici (zahtjev korisnika 18.12.2026.) |
| followup_after_days | smallint null | prijedlog datuma za "Zakaži kontrolu" |
| patient_instructions | text null | ide u mailove (`{upute_usluge}`) |
| slot_step_minutes | smallint null | override pravila |
| min_booking_notice_hours | smallint null | override |
| min_cancel_notice_hours | smallint null | override |
| max_booking_days | smallint null | override |
| max_per_day | smallint null | najviše termina ove usluge po djelatniku u lokalnom danu, sve lokacije zajedno; null = bez ograničenja |

Pivot: `service_user` (service_id, user_id), `location_service` (location_id, service_id).

## work_schedules
| Kolona | Tip | Napomena |
|---|---|---|
| user_id, location_id | FK | |
| weekday | tinyint | ISO: 1 = ponedjeljak … 7 = nedjelja |
| starts_at, ends_at | time | lokalno vrijeme (Europe/Zagreb) |
| valid_from, valid_until | date null | null = bez ograničenja |

Validacija: za istog korisnika i dan u tjednu intervali se ne smiju preklapati ni preko različitih lokacija (uz preklapanje perioda valjanosti).

## schedule_exceptions (S)
Soft delete je potreban da ručno obrisani blagdan ostane obrisan (`holidays:sync` ga ne vraća).

| Kolona | Tip | Napomena |
|---|---|---|
| user_id | FK null | null = svi korisnici |
| location_id | FK null | null = sve lokacije |
| type | `closed` \| `extra_open` | |
| date_from, date_until | date | uključivo |
| time_from, time_until | time null | null = cijeli dan |
| reason | string | npr. "Božić", "Godišnji" |
| source | `manual` \| `holiday` | |
| created_by | FK users null | |

`extra_open` zahtijeva `user_id`, `location_id` i vremena.

## patients (S)
| Kolona | Tip |
|---|---|
| first_name, last_name, email, phone, date_of_birth | text (E, CipherSweet) |
| pending_email, pending_phone | text null (E, CipherSweet, bez blind indexa) — drugačiji kontakt iz online rezervacije dok ga osoblje ne preuzme ili odbaci (`07-pacijenti.md`) |
| privacy_consent_at | datetime |
| merged_into_id | FK patients null |
| last_activity_at | datetime (za GDPR rok čuvanja) |
| anonymized_at | datetime null |

Blind indexi se spremaju u tablicu `blind_indexes` iz paketa (vidi `07-pacijenti.md`).

## appointments (S)
| Kolona | Tip | Napomena |
|---|---|---|
| patient_id, user_id, location_id, service_id | FK | |
| starts_at, ends_at | datetime (UTC) | samo usluga; `ends_at` zadano početak + trajanje usluge, osoblje ga može promijeniti (`04-dostupnost.md` → Trajanje termina) |
| blocked_from, blocked_until | datetime (UTC) | s bufferima; koristi se za preklapanja |
| status | AppointmentStatus | `09-statusi.md` |
| source | `online` \| `phone` \| `in_person` | |
| created_by | FK users null | null = pacijent online |
| custom_fields | text (E, Laravel `encrypted:array`) | `{field_id: {label, value}}` — label se kopira (snapshot) |
| outside_policy | bool | admin unio izvan pravila/radnog vremena |
| verification_token_hash, verification_expires_at | | samo za online |
| manage_token_hash | char(64) | link za potvrdu/otkazivanje |
| manage_token_encrypted | text null (E, Laravel `encrypted`) | isti token za linkove u mailovima (odluka 18) |
| verified_at, patient_confirmed_at, arrived_at, completed_at, cancelled_at | datetime null | |
| cancelled_by | `patient` \| `clinic` null | |
| cancellation_reason | string null | |
| followup_of_id | FK appointments null | kontrola nastala iz ovog termina |

Indeksi: `(user_id, blocked_from)`, `(location_id, starts_at)`, `(patient_id, starts_at)`, `(status)`, unique `manage_token_hash`.
Datumi s vremenom idu kroz cast `App\Casts\UtcDateTime`: uvijek se pretvaraju u UTC prije spremanja, jer Laravelov `datetime` bi zapisao lokalno vrijeme. U activity logu `custom_fields` i `cancellation_reason` su `[redacted]`, a hashevi tokena se ne bilježe.
Tablice `appointments` i `patients` su kreirane u Fazi 2 (trebaju za zauzetost). `cancelled_by` je enum `CancelledBy`.

## patient_not_duplicates
patient_id, other_patient_id (uvijek manji id prvi), created_by — unique par. Parovi označeni "nije duplikat".

## booking_fields (S)
label, help_text, type (`checkbox`, `text`, `textarea`, `select`, `radio`, `date`), options (json), is_required, applies_to_all_services (bool), is_active, sort.
Pivot `booking_field_service` kad `applies_to_all_services = 0`.
`BookingField::snapshot($service, $answers)` gradi `custom_fields`: samo aktivna polja te usluge, bez praznih odgovora; neoznačena neobavezna kućica se ne sprema.

## comments (S)
commentable_type, commentable_id, user_id, body (E, Laravel `encrypted`). `user_id` se postavlja na prijavljenog korisnika; `isEditableBy($user)` vraća true samo za autora.

## day_notes
Bilješka dana na kalendarima (zahtjev korisnika 14.12.2026.): `date` date unique (lokalni datum), `body` text (šifrirano, APP_KEY), `user_id` FK null (zadnji urednik), timestamps, soft delete. Jedna po danu; prazan tekst = brisanje, novi tekst vraća obrisanu.

## Tagovi
`spatie/laravel-tags` — tipovi `appointment` i `patient` (`App\Models\Tag::TYPE_*`). Tablica `tags` ima dodatne kolone `color` char(7) null i `deleted_at` (soft delete: obrisani tag nestaje sa zapisa, iz prijedloga i filtera; veze u `taggables` ostaju za vraćanje).

## email_templates (S)
| Kolona | Napomena |
|---|---|
| name | interni naziv |
| event | MailEvent (`08-emailovi.md`) |
| recipient | `patient` \| `staff` |
| subject, body_markdown | s varijablama `{…}` |
| is_active | |
| offset_minutes | samo za `reminder`: koliko prije početka |
| location_id, service_id | null = vrijedi za sve |

`recipient` se postavlja iz eventa (`MailEvent::recipient()`). Zadani predlošci dolaze migracijom.

## sent_reminders
appointment_id, email_template_id — unique par (sprječava dvostruko slanje).

## mail_logs
appointment_id null, patient_id null, user_id null, email_template_id null, event, recipient_email (E, Laravel `encrypted`), subject, status (`queued`, `sent`, `failed`, `skipped`), error (text null), sent_at. Nema soft deletea (zapis, ne podatak koji se uređuje).

## settings (spatie/laravel-settings)
`BookingSettings`: slot_step_minutes (15), min_booking_notice_hours (24), min_cancel_notice_hours (24), confirm_window_hours (48; 0 = potvrda dolaska bilo kada, N = tek od N h prije termina), max_booking_days (60), verification_ttl_minutes (60), online_booking_enabled, online_booking_paused_from/_until, online_booking_message, daily_agenda_time ("06:30"), staff_assignment (`previous_staff` | `least_busy`).
`ClinicSettings`: name, phone, email, website, privacy_policy_url, logo_path, retention_years (npr. 5).
Grupe `booking` i `clinic`; zadane vrijednosti u `database/settings/` (pokreće ih `php artisan migrate`). Datumi pauze su stringovi `Y-m-d`. Promjene se bilježe u activity log (`log_name = settings`) preko `App\Listeners\LogSettingsChanges`.

## activity_log
`spatie/laravel-activitylog` na: Appointment, Patient, WorkSchedule, ScheduleException, Service, Location, User, EmailTemplate, settings. Za Patient i šifrirana polja bilježi se **samo naziv polja**, nikad vrijednost.
Implementacija: trait `App\Models\Concerns\LogsChanges` (samo promijenjena polja, u koloni `attribute_changes`). Polja iz `$activityRedacted` bilježe se s vrijednošću `[redacted]`, a polja iz `$activityIgnored` se ne bilježe uopće. Za User su redacted `password` i MFA polja, a ignored `remember_token`. Kod `created` model se ne čita ponovno iz baze (paket inače radi `fresh()`); kod izmjena se čita, zbog šifriranih polja.
