# Farmakoterapijsko savjetovalište — Booking

Laravel + Filament aplikacija za naručivanje pacijenata na fizičke posjete.
Javna stranica = booking; osoblje radi u `/admin`.

## Kako čitati dokumentaciju (štedi tokene)
**Ne učitavaj cijeli `docs/`.** Otvori samo datoteku koja odgovara zadatku:

| Zadatak | Datoteka |
|---|---|
| Opseg, rječnik, što NIJE u projektu | `docs/01-pregled.md` |
| Paketi, verzije, struktura koda | `docs/02-stack.md` |
| Tablice, kolone, relacije | `docs/03-model-podataka.md` |
| Računanje slobodnih termina, pravila, iznimke, blagdani, prekidači | `docs/04-dostupnost.md` |
| Javni booking flow, tokeni, potvrda, otkazivanje | `docs/05-javni-booking.md` |
| Filament admin: kalendari, agenda, ručni unos, akcije | `docs/06-admin.md` |
| Pacijenti: šifriranje, pretraga, duplikati, GDPR brisanje | `docs/07-pacijenti.md` |
| Email predlošci, podsjetnici, mail log | `docs/08-emailovi.md` |
| Statusi termina i prijelazi | `docs/09-statusi.md` |
| Sigurnost i GDPR | `docs/10-sigurnost-gdpr.md` |
| Obavezni testovi | `docs/11-testovi.md` |
| Plan rada (checklist) | `docs/12-plan.md` |
| Odluke i otvorena pitanja | `docs/13-odluke.md` |
| Puštanje u produkciju (redoslijed) | `docs/odrzavanje/00-produkcija-korak-po-korak.md` |
| Deploy, cron, backup, ključevi, problemi | `docs/odrzavanje/*.md` |

## Nepromjenjiva pravila
1. UI na hrvatskom (`lang/hr`), kod i identifikatori na engleskom.
2. Baza čuva vrijeme u **UTC**; sva logika rasporeda radi u **`Europe/Zagreb`** s `CarbonImmutable`.
3. Slobodne termine računa **isključivo** `App\Services\Availability\AvailabilityService`.
4. Termin se kreira/premješta/mijenja mu se kraj **isključivo** kroz `App\Actions\Appointments\CreateAppointment` / `MoveAppointment` / `ChangeAppointmentEnd` (transakcija + lock + ponovna provjera).
5. Status termina mijenja se **isključivo** kroz `$appointment->transitionTo(AppointmentStatus $to)` (vidi `docs/09-statusi.md`).
6. Osobni podaci pacijenta su šifrirani (CipherSweet). **Nikad** `where('first_name', …)` — koristi `App\Services\Patients\PatientSearch`.
7. PII ne ide u: aplikacijske logove, activity log (samo nazivi promijenjenih polja), URL-ove, naslove mailova.
8. Email predlošci se renderiraju **samo** kroz `App\Services\Mail\TemplateRenderer` — nikad Blade iz baze.
9. Nema permisija: svaki aktivni korisnik može sve. Brisanje = soft delete.
10. Svaka funkcionalnost ima Pest test; `php artisan test` mora proći prije commita.
11. Kad mijenjaš shemu ili ponašanje, ažuriraj **pripadnu** docs datoteku (kratko) i označi stavku u `docs/12-plan.md`.
12. Svako polje u adminu ima tooltip `->tip('Opis. Primjer: …')`; datumi se prikazuju kao `dd.mm.yyyy.` (`01.03.2027.`), vrijeme 24-satno (`H:i`). Popisi eager loadaju relacije (izvan produkcije lazy loading baca grešku).

## Naredbe
```bash
php artisan test                 # testovi
php artisan booking:diagnose     # zašto nema termina (vidi docs/odrzavanje/05-problemi.md)
php artisan holidays:sync 2027   # uvoz blagdana
./vendor/bin/pint                # code style
```
