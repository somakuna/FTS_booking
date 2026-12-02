# 06 — Admin (Filament, `/admin`)

Pristup: `User::canAccessPanel()` → `is_active`. MFA opcionalna (korisnik je uključuje u profilu). Nema permisija.

## Navigacija
**Rad**
- **Moj dan** (dashboard): današnji termini prijavljenog korisnika s brzim akcijama (Došao / Nije došao / Završen); widget "Sutra — nisu potvrdili dolazak"; broj novih online rezervacija od jučer.
- **Kalendar**: prikaz po resursima (stupac = korisnik) za dan/tjedan + mjesečni prikaz. Filteri: lokacija, korisnik, usluga, status, tag. Boja = korisnik (ili usluga, prekidač). Klik na prazno mjesto otvara novi termin s predodabranim korisnikom i vremenom. Drag & drop poziva `MoveAppointment` (s potvrdom i opcijom slanja maila).
- **Moj kalendar**: tjedni prikaz samo za prijavljenog korisnika.
- **Agenda**: popis po danima (filteri kao u kalendaru), stranica za ispis `/admin/agenda/print`.
- **Termini**: tablica (datum, vrijeme, pacijent, usluga, lokacija, korisnik, status, tagovi). Filteri, grupne akcije (promjena statusa, tag), export CSV.
- **Pacijenti**: vlastita pretraga (`PatientSearch`). Detalji: termini (nadolazeći / prošli / otkazani i nedolasci), komentari, tagovi, poslani mailovi, gumb "Novi termin", akcija "Spoji s…", "Izvoz podataka (GDPR)". Podstranica "Mogući duplikati".

**Postavke**
- **Lokacije**, **Usluge** (s pravilima i dodjelom korisnika/lokacija), **Dodatna polja**.
- **Raspored**: po korisniku tjedna mreža po lokaciji i periodu valjanosti; validacija preklapanja.
- **Neradni dani i iznimke**: popis + kalendar; gumb "Uvezi blagdane za godinu".
- **Predlošci mailova**: editor, popis varijabli, pregled na testnom terminu, "Pošalji testni mail".
- **Osoblje**: CRUD, prekidač online bookinga, postavke obavijesti. Korisnici se deaktiviraju, ne brišu.
- **Opće postavke**: pravila rezerviranja, globalni prekidač, podaci ustanove, rok čuvanja.
- **Mail log**, **Audit log** (samo čitanje).

### Implementirano (Faza 1)
- URL-ovi: `/admin/lokacije`, `/usluge`, `/osoblje`, `/raspored`, `/iznimke`, `/opce-postavke`. Sve je u grupi navigacije "Postavke".
- Zajednička sekcija za prekidač online naručivanja je `App\Filament\Schemas\OnlineBookingSection` (korisnik, lokacija, globalno).
- Osoblje: nema akcije brisanja. Korisnik ne može sam sebe deaktivirati.
- Raspored: tablica grupirana po korisniku; validacija preklapanja kroz `WorkSchedule::findOverlap()` (poruka navodi dan, vrijeme i lokaciju). Tjedna mreža je za kasnije.
- Usluge: dodjela lokacija i osoblja (CheckboxList); prazna pravila prikazuju globalnu vrijednost kao placeholder.
- Formati: datumi `d.m.Y.`, datum i vrijeme u `Europe/Zagreb` (`FilamentTimezone`). Polja lokalnog vremena (`TimePicker`) i datuma se ne pretvaraju između zona (`AppServiceProvider::configureFilament`).

## Ručni unos termina
Forma:
1. **Pacijent** — autocomplete preko `PatientSearch` (ime, prezime, telefon, email, datum rođenja); ili "Novi pacijent" inline. Pri kreiranju novog odmah se prikazuju mogući duplikati.
2. **Lokacija → Usluga → Korisnik** (filtrirano prema dodjelama).
3. **Datum → slobodni slotovi** (bez javnih pravila najave/horizonta, ali s rasporedom i zauzetošću).
4. Opcija **"Ručno vrijeme"**: bilo koji početak; ako je izvan rasporeda ili se preklapa, prikazuje se upozorenje i traži kućica "Svjesno unosim izvan rasporeda" → `outside_policy = 1`.
5. **Izvor**: telefon / osobno.
6. Dodatna polja usluge (nisu obavezna u adminu).
7. **"Pošalji potvrdu pacijentu"** (zadano uključeno ako pacijent ima email).

Ručno uneseni termin odmah dobiva status `booked` (bez verifikacije) i `manage_token`.

## Akcije na terminu
Potvrdio dolazak · Došao · Završen · Nije došao · Otkaži (razlog, "obavijesti pacijenta") · Premjesti (novi slot, "obavijesti pacijenta") · Zakaži kontrolu (usluga po izboru, datum predložen kao `starts_at + followup_after_days`, `followup_of_id`) · Pošalji mail iz ručnog predloška · Tagovi · Komentari.

Dozvoljene akcije ovise o statusu (`09-statusi.md`); nedozvoljene se ne prikazuju.

## Komentari i tagovi
- Komentari: relation manager na terminu i pacijentu; autor i vrijeme; tekst šifriran. Uređivanje samo vlastitih komentara (jedina iznimka od "svi sve" — autorstvo, ne permisija).
- Tagovi: slobodan unos s prijedlozima postojećih; boja taga u postavkama.
