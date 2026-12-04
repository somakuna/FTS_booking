# 09 — Statusi termina

`AppointmentStatus` (string backed enum):

| Status | Značenje | Zauzima vrijeme |
|---|---|---|
| `pending_verification` | online rezervacija čeka klik na link | da, dok `verification_expires_at > now` |
| `expired` | link nije kliknut na vrijeme | ne |
| `booked` | rezerviran | da |
| `patient_confirmed` | pacijent potvrdio dolazak | da |
| `arrived` | pacijent došao | da |
| `completed` | posjeta završena | da |
| `no_show` | nije došao | da (prošlost) |
| `cancelled` | otkazan (`cancelled_by` = patient/clinic) | ne |

## Dozvoljeni prijelazi
| Iz | U | Tko | Postavlja | Mail |
|---|---|---|---|---|
| pending_verification | booked | pacijent (link) | `verified_at` | `booked`, `new_booking_staff` |
| pending_verification, expired | booked | admin ("Potvrdi rezervaciju", npr. telefonom; uz provjeru slota) | `verified_at` | `booked` samo uz "pošalji mail"; `new_booking_staff` i zvonce osim kad djelatnik potvrđuje svoj termin |
| pending_verification | expired | sustav | — | — |
| booked | patient_confirmed | pacijent (link) / admin | `patient_confirmed_at` | `patient_confirmed_staff` (samo link) |
| booked, patient_confirmed | arrived | admin | `arrived_at` | — |
| arrived | completed | admin | `completed_at` | — |
| booked, patient_confirmed | completed | admin | `arrived_at` (ako je prazan), `completed_at` | — |
| booked, patient_confirmed | no_show | admin (tek nakon `starts_at`) | — | — |
| booked, patient_confirmed | cancelled | pacijent (link, unutar roka) | `cancelled_at`, `cancelled_by=patient` | `cancelled_by_patient`, `…_staff` |
| booked, patient_confirmed, pending_verification | cancelled | admin | `cancelled_at`, `cancelled_by=clinic`, razlog | `cancelled_by_clinic` (opcionalno) |
| no_show, completed | arrived / completed | admin (ispravak) | | — |
| cancelled | booked | admin (vraćanje, uz provjeru slota) | čisti `cancelled_*` | — |

Implementacija: `Appointment::transitionTo(AppointmentStatus $to, Actor $actor = Actor::Clinic, array $context = [])` provjerava tablicu (`AppointmentStatus::canTransitionTo($to, $actor)`), postavlja timestampove, sprema, bilježi activity log i šalje evente (`AppointmentStatusChanged`) na koje su vezani mailovi. Nedozvoljen prijelaz baca `InvalidStatusTransition`.
- `Actor`: `patient` (link), `clinic` (admin), `system` (zadaci). Tablica prijelaza je u `AppointmentStatus::transitions()`; za UI služi `nextFor($actor)`.
- Context: `now`, `reason` (otkazivanje od strane ustanove), `force` (vraćanje otkazanog termina u zauzet slot postavlja `outside_policy`), `notify_patient` (ide u event).
- Izravna promjena `status` (`update(['status' => …])`) baca `LogicException`. `MoveAppointment` koristi `resetStatusAfterMove()`.
- Ispravak `completed → arrived` briše `completed_at`.
- Ručna potvrda (zahtjev korisnika 04.12.2026., za pacijente koji ne koriste mail): context `notify_patient`, `confirmed_by`, `force`. Slot se provjerava kao kod vraćanja otkazanog (nakon isteka je bio oslobođen); zauzet ili izvan rasporeda samo uz `force` → `outside_policy`.

`Premještanje` nije promjena statusa (`MoveAppointment`); briše `patient_confirmed_at` i vraća status na `booked`.
