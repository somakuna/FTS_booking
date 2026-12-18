# 06 — Admin (Filament, `/admin`)

Pristup: `User::canAccessPanel()` → `is_active`. MFA opcionalna (korisnik je uključuje u profilu). Nema permisija.

## Navigacija
**Rad**
- **Moj dan** (dashboard): današnji termini prijavljenog korisnika s brzim akcijama (Došao / Nije došao / Završen); widget "Sutra — nisu potvrdili dolazak"; broj novih online rezervacija od jučer.
- **Kalendar – osoblje** (`/admin/kalendar`): prikaz po resursima (stupac = korisnik) za dan/tjedan + mjesečni prikaz. Filteri: lokacija, korisnik, usluga, status, tag. Boja = korisnik (ili usluga ili lokacija, prekidač). Kad postoji više lokacija, termin ima naziv lokacije u naslovu i traku u boji lokacije. U dnevnom i tjednom prikazu radno vrijeme (raspored + dodatni sati − zatvaranja, bez oduzimanja termina; `AvailabilityService::workingHours`) je siva pozadina s gornjim rubom u boji lokacije. Klik na prazno mjesto otvara novi termin s predodabranim korisnikom i vremenom. Drag & drop poziva `MoveAppointment` (s potvrdom i opcijom slanja maila).
- **Kalendar – lokacije** (`/admin/kalendar-lokacije`, zahtjev korisnika 11.12.2026.): stupac = aktivna lokacija (filter lokacija bira stupce), termini u boji djelatnika (ime djelatnika na kraju naslova), legenda s bojama djelatnika. Radno vrijeme je siva pozadina u stupcu lokacije s gornjim rubom u boji djelatnika. Klik na prazno otvara novi termin s lokacijom (`?location=`); drag & drop u drugi stupac premješta na tu lokaciju (isti djelatnik), unutar stupca lokacija ostaje ista. Otvara se na tjednom prikazu (svaki dan podijeljen po lokacijama; zahtjev korisnika 14.12.2026.). `App\Filament\Widgets\LocationsCalendar` nasljeđuje `AppointmentsCalendar` (kukice `resourceIdFor`, `eventTitle`, `workingHourEvent`, `columnPrefill`, `droppedColumn`, `showsLocation`).
- **Moj kalendar**: tjedni prikaz samo za prijavljenog korisnika; zadana boja termina = lokacija. U izborniku odmah ispod "Moj dan".
- Prelazak mišem preko termina (sva tri kalendara) otvara karticu s detaljima: datum i vrijeme; bedževi statusa, "Izvan rasporeda", "Kontrola" i tagova; pacijent i telefon, usluga, djelatnik i lokacija (bedž u svojoj boji), izvor, dodatna polja. Kartica je Blade `filament/calendar/event-tooltip` renderiran na serveru (escapeano) u `extendedProps.tooltip`; `AppointmentsCalendar::eventContent()` je prikazuje Filamentovim `x-tooltip` (tippy). Zahtjev korisnika 11.12.2026.
- **Zatvoreno vrijeme** (sva tri kalendara, zahtjev korisnika 14.12.2026.): neradne iznimke (blagdani, godišnji, zatvorena lokacija) su crveno šrafirana pozadina s natpisom "Zatvoreno · razlog" (`Concerns\ShowsClosures`). Kalendar – osoblje i Moj kalendar: iznimka za sve u svim stupcima, osobna u stupcu te osobe. Kalendar – lokacije: blagdan i zatvorena lokacija, osobni godišnji ne (lokacija radi). Iznimke koje se u istom stupcu preklapaju spajaju se u jedan blok s oba razloga ("Zatvoreno · Zimski GO, Božić"), da se natpisi ne prekrivaju.
- **Bilješka dana** (sva tri kalendara, zahtjev korisnika 14.12.2026.): red "Bilješke" na vrhu dnevnog i tjednog prikaza; klik u njega (ili na bilješku) otvara bilješku tog dana. Vide je svi, u svakom stupcu tog dana; puni tekst i autor u tooltipu. Prazno = obriši. Klik na dan u mjesečnom prikazu i dalje otvara novi termin. `Concerns\HasDayNotes`, model `DayNote`.
- **Subote i nedjelje** se mogu sakriti na profilu ("Subote i nedjelje u kalendaru", samo za tog korisnika; zahtjev korisnika 14.12.2026.).
- Kartica na prelazak mišem nema dodatnih polja ni natpisa "Klik otvara termin" (zahtjev korisnika 14.12.2026.).
- Kratki termini (15–30 min) u dnevnom/tjednom prikazu pišu vrijeme i naslov u jednom retku, odrezano s "…"; tekst nikad ne izlazi iz termina (CSS container query u `theme.css`, zahtjev korisnika 18.12.2026.). Sve piše na kartici pri prelasku mišem.
- Sva tri kalendara koriste punu širinu stranice (`$maxContentWidth = Width::Full`), zahtjev korisnika 11.12.2026.
- Boje djelatnika, usluga i lokacija: forme primaju samo `#rrggbb`; sve što boju stavlja u CSS ide kroz `App\Support\HexColor` (neispravna vrijednost → zadana smaragdna).
- **Agenda**: popis po danima (filteri kao u kalendaru), stranica za ispis `/admin/agenda/print`.
- **Termini**: tablica (datum, vrijeme, pacijent, usluga, lokacija, korisnik, status, tagovi). Filteri (i "U neradnom vremenu" za termine jednog zatvaranja), grupne akcije (promjena statusa, promjena djelatnika, otkazivanje s razlogom i mailom, tag), export CSV.
- **Pacijenti**: vlastita pretraga (`PatientSearch`). Detalji: termini (nadolazeći / prošli / otkazani i nedolasci), komentari, tagovi, poslani mailovi, gumb "Novi termin", "Provjeri kontakt" (drugačiji kontakt iz online rezervacije, `07-pacijenti.md`), akcija "Spoji s…", "Izvoz podataka (GDPR)". Podstranica "Mogući duplikati".

**Postavke**
- **Lokacije**, **Usluge** (s pravilima i dodjelom korisnika/lokacija), **Dodatna polja**.
- **Raspored**: po korisniku tjedna mreža po lokaciji i periodu valjanosti; validacija preklapanja.
- **Neradni dani i iznimke**: popis + kalendar; gumb "Uvezi blagdane za godinu". Kod dodavanja "Korisnici" je višestruki odabir: za svakog odabranog sprema se zasebna iznimka (npr. svi osim jedne osobe na godišnjem), prazno = svi; uređivanje je po jednom korisniku (zahtjev korisnika 14.12.2026.). Zatvaranje preko postojećih termina: upozorenje u formi i "Riješi termine" (`04-dostupnost.md` → Zatvaranje s postojećim terminima).
- **Predlošci mailova**: editor, popis varijabli, pregled na testnom terminu, "Pošalji testni mail".
- **Osoblje**: CRUD, prekidač online bookinga, postavke obavijesti. Korisnici se deaktiviraju, ne brišu.
- **Usluge**: i "Najviše dnevno po djelatniku" (`max_per_day`, `04-dostupnost.md`).
- **Usluge → Prikaz**: "Aktivna" i "Online naručivanje" (zahtjev korisnika 18.12.2026.): aktivna bez online = samo ručni unos osoblja, ne vidi se na javnoj stranici; neaktivna se ne nudi nigdje (prekidač "Online naručivanje" je tada onemogućen). Tablica usluga ima stupac "Online".
- **Opće postavke**: pravila rezerviranja (i "Potvrda dolaska najranije", `05-javni-booking.md`), globalni prekidač, podaci ustanove, rok čuvanja.
- **Mail log**, **Audit log** (samo čitanje).

### Implementirano (Faza 1)
- URL-ovi: `/admin/lokacije`, `/usluge`, `/osoblje`, `/raspored`, `/iznimke`, `/opce-postavke`. Sve je u grupi navigacije "Postavke", poredano po učestalosti korištenja: Raspored, Neradni dani i iznimke, Osoblje, Mail log, Usluge, Lokacije, Predlošci mailova, Tagovi, Dodatna polja, Opće postavke.
- Zajednička sekcija za prekidač online naručivanja je `App\Filament\Schemas\OnlineBookingSection` (korisnik, lokacija, globalno).
- Osoblje: nema akcije brisanja. Korisnik ne može sam sebe deaktivirati.
- Raspored: tablica grupirana po korisniku; validacija preklapanja kroz `WorkSchedule::findOverlap()` (poruka navodi dan, vrijeme i lokaciju).
- **Tjedni raspored** (`/admin/raspored/tjedni?user=ID`, gumb "Uredi tjedni raspored" i akcija "Tjedni" u tablici): cijeli tjedan jednog djelatnika bez kartica — sedam redova jedan ispod drugog: kvačica s punim nazivom dana (radi ili ne), lokacija, od, do; "Podijeljeno" otvara drugo vrijeme istog dana (popodne ili druga lokacija). Naslovi stupaca (Dan, Lokacija, Od, Do, Podijeljeno) nose tooltipove, polja po danima ih nemaju da red ostane u jednoj liniji. Period s više od dva vremena u danu uređuje se samo u popisu unosa (stranica upozorava i ne sprema). "Kopiraj ponedjeljak na Uto–Pet" puni radne dane. Novi period počinje s Pon–Pet 08:00–16:00. Bira se **period** (stalni, "01.07.2027. – 31.08.2027.", "+ Novi period"); spremanje zamjenjuje sve unose tog perioda (`App\Actions\Schedules\SaveWeeklySchedule`, u transakciji: preklapanja unutar dana i s drugim periodima → ništa se ne mijenja, poruka navodi dan i vremena). Za novi period kućica "Završi dosadašnji raspored dan prije" zatvara otvorene periode (npr. novi raspored od 01.01.2028. → stari do 31.12.2027.). Pojedinačni unos ostaje za iznimne slučajeve.
- Usluge: dodjela lokacija i osoblja (CheckboxList); prazna pravila prikazuju globalnu vrijednost kao placeholder.
- Formati: datumi `d.m.Y.`, datum i vrijeme u `Europe/Zagreb` (`FilamentTimezone`). Datumi se ne pretvaraju između zona (`AppServiceProvider::configureFilament`).
- Vrijeme u danu bira se iz popisa s pretragom (`App\Filament\Forms\TimeSelect`, stanje `"H:i"`, 06:00–22:00): korak 5 min za početak termina (ručni unos, Premjesti), 15 min za raspored, iznimke i slanje agende. Vrijednost izvan popisa (stari podatak) dodaje se kao opcija. Zamjena za `TimePicker`, zahtjev korisnika 11.12.2026.

### Implementirano (Faza 4)
- URL-ovi (grupa "Rad"): `/admin` (Moj dan), `/kalendar`, `/moj-kalendar`, `/agenda` (+ `/agenda/print`), `/termini` (`/termini/novi`, `/termini/{id}`), `/pacijenti` (`/novi`, `/duplikati`, `/{id}`, `/{id}/uredi`). U "Postavke": `/dodatna-polja`, `/tagovi`.
- Akcije na terminu su na jednom mjestu: `App\Filament\Actions\AppointmentActions` (tablica, detalji, kalendar, Moj dan). Termin nema formu za uređivanje.
- Ručni unos: `AppointmentBookingForm` (forma + `save()` → `CreateAppointment`). Query parametri `?patient=`, `?followup=`, `?start=`, `?user=`, `?location=` nose samo id-eve i vrijeme.
- Kalendar: `App\Filament\Widgets\AppointmentsCalendar` (vrijeme uvijek u Europe/Zagreb), `MyCalendar` za "Moj kalendar". Osoblje (stupci) i sve lokacije čitaju se jednom po zahtjevu i dijele između stupaca, termina i radnog vremena (`staff()`, `locations()`; Moj kalendar uzima prijavljenog korisnika bez upita), test "without duplicate queries". Klik na termin otvara detalje (`/admin/termini/{id}`; u guava/calendar treba `$eventClickEnabled = true`), klik na prazno "Novi termin", drag & drop otvara potvrdu premještanja (s "obavijesti pacijenta" i kućicom za izvan rasporeda). Lokacija se postavlja na onu na kojoj novi djelatnik po rasporedu radi u novo vrijeme (npr. s Marice iz Runjaninove na Ivicu u Siget), i ponovno kad se u prozoru promijeni djelatnik, datum ili sat; ako tada ne radi nigdje, ostaje stara lokacija uz upozorenje "Izvan rasporeda" (zahtjev korisnika 05.12.2026.). Pomicati se mogu samo `booked` i `patient_confirmed`. Povlačenje donjeg ruba termina otvara "Promijeni kraj" s novim krajem (`onEventResize`, kao drag & drop: kalendar se vrati dok se ne potvrdi); moguće za `pending_verification`, `booked`, `patient_confirmed` i `arrived`. Filteri i "boja po djelatniku/usluzi" su u gumbu "Filteri". Status termina je mala ikona u gornjem desnom kutu (klasa `fts-status-{status}`, ikone u `resources/css/filament/admin/theme.css` generirane iz `AppointmentStatus::calendarMark()`), legenda je iznad kalendara (kalendar je footer widget stranice), uz radno vrijeme i boje lokacija.
- Lokacija se u popisima (termini, agenda, Moj dan, raspored, iznimke, detalji termina) prikazuje kao bedž u boji lokacije (`App\Filament\Support\LocationBadge`).
- Zajednički filteri (kalendar, agenda, ispis): `App\Support\AppointmentFilters` (prazan status = svi osim otkazanih i isteklih).
- Termini: pretraga po pacijentu kroz `PatientSearch`, zadano od danas. Grupne akcije: promjena statusa (nedozvoljeni se preskaču) i tag. CSV (`;`, UTF-8 BOM, zaštita od formula) — izvoz se bilježi u activity log (samo broj redaka).
- Pacijenti: tablica i globalna pretraga (Ctrl+K) kroz `PatientSearch`; sortiranje po imenu nije moguće (šifrirano), zadano najnoviji. Forma odmah prikazuje moguće duplikate.
- Moj dan: moji današnji termini (Došao / Završen / Nije došao), sutrašnji nepotvrđeni (svi djelatnici, "Potvrdio dolazak"), brojke.
- Komentari: `App\Filament\RelationManagers\CommentsRelationManager` na terminu i pacijentu, uvijek otvoren ispod podataka (trait `App\Filament\Concerns\ShowsComments` na stranici; NIJE u `getRelations()`, inače bi bio i tab).
- Svako polje ima tooltip `->tip('Opis. Primjer: …')` (svijetlo sivi upitnik); vrijeme je 24-satno. Upitnici nisu u Tab redoslijedu: Tab ide s polja na polje (`filament/hint-icons-no-tab`, render hook u `AdminPanelProvider`; zahtjev korisnika 14.12.2026.).
- Napomena za kod: Filament closure parametre ubacuje po imenu — u `modifyQueryUsing`/`queries` parametar mora biti `$query`.

## Ručni unos termina
Forma:
1. **Pacijent** — autocomplete preko `PatientSearch` (ime, prezime, telefon, email, datum rođenja); ili "Novi pacijent" inline. Pri kreiranju novog odmah se prikazuju mogući duplikati.
2. **Lokacija → Usluga → Korisnik** (filtrirano prema dodjelama).
3. **Datum → slobodni slotovi** (bez javnih pravila najave/horizonta, ali s rasporedom i zauzetošću).
4. **"Trajanje (min)"**: prazno znači trajanje usluge. Kraće trajanje nudi i početke u koje stane samo ono (`04-dostupnost.md` → Trajanje termina).
5. Opcija **"Ručno vrijeme"**: bilo koji početak; ako je izvan rasporeda ili se preklapa, prikazuje se upozorenje i traži kućica "Svjesno unosim izvan rasporeda" → `outside_policy = 1`.
6. **Izvor**: telefon / osobno.
7. Dodatna polja usluge (nisu obavezna u adminu ni kad su obavezna u javnoj formi; sekcija to i piše).
8. **"Pošalji potvrdu pacijentu"** (zadano uključeno ako pacijent ima email).

Ručno uneseni termin odmah dobiva status `booked` (bez verifikacije) i `manage_token`.

## Akcije na terminu
Potvrdi rezervaciju (online termin koji čeka potvrdu maila ili je istekao, npr. potvrđen telefonom; opcija "pošalji mail", `09-statusi.md`) · Potvrdio dolazak · Došao · Završen · Nije došao · Vrati na „Rezerviran”/„Potvrdio dolazak” (slučajno pritisnut Došao/Završen/Nije došao; i brzi gumb u "Moj dan") · Otkaži (razlog, "obavijesti pacijenta") · Premjesti (novi slot, "obavijesti pacijenta") · Promijeni kraj (novi kraj s prikazom trajanja; kraće oslobađa ostatak vremena, duže preko zauzetog traži kućicu; isto i povlačenjem donjeg ruba termina u kalendaru; uz "Kraj" na terminu piše npr. "(40 min, usluga 90 min)"; zahtjev korisnika 17.12.2026.) · Promijeni djelatnika (isto vrijeme i lokacija, uz ime piše je li slobodan; skupno za označene termine, npr. kad je netko bolestan — neprebacivi se preskaču i navode) · Zakaži kontrolu (usluga po izboru, datum predložen kao `starts_at + followup_after_days`, `followup_of_id`) · Pošalji mail iz ručnog predloška · Tagovi · Komentari.

Dozvoljene akcije ovise o statusu (`09-statusi.md`); nedozvoljene se ne prikazuju.

## Komentari i tagovi
- Komentari: relation manager na terminu i pacijentu, uvijek vidljiv u sekciji "Komentari" odmah ispod podataka (ne u tabu: glavni kanal komunikacije, zahtjev korisnika 05.12.2026.), prikazan kao chat (`resources/views/filament/comments/thread.blade.php`): najstariji gore, najnoviji dolje, polje za pisanje ispod punom širinom (Ctrl+Enter šalje), a ispod njega u istom redu "Obavijesti osoblje" i "Pošalji"; inicijali, autor, vrijeme, "(uređeno)", spomenuti kao @Ime, komentari u kojima je prijavljeni spomenut su istaknuti; tekst šifriran. Uređivanje samo vlastitih komentara (jedina iznimka od "svi sve" — autorstvo, ne permisija). Chat zamjenjuje tablicu relation managera, pa `thread.blade.php` sam iscrtava `<x-filament-actions::modals />` (bez toga "Uredi"/"Obriši" ne otvaraju prozor; ispravljeno 14.12.2026.).
- **Obavijesti osoblje** (polje u komentaru): odabrani djelatnici (tablica `comment_mentions`) dobiju obavijest na zvoncu u adminu (Filament database notifications, osvježavanje svakih 30 s) s linkom na termin ili pacijenta. Obavještavaju se samo novododani i aktivni, nikad autor. Obavijest je u tablici `notifications` nešifrirana, pa sadrži samo autora i termin ("Ivo · termin 01.03.2027. 09:00" ili "pacijent #ID"), bez imena pacijenta i teksta komentara (`App\Actions\Comments\NotifyMentions`).
- **Nova online rezervacija:** kad pacijent potvrdi online rezervaciju (link iz maila), djelatnik kojem je termin dodijeljen dobije obavijest na zvoncu: "Nova online rezervacija" s uslugom, lokacijom, datumom i vremenom te linkom na termin; bez podataka pacijenta (`App\Actions\Appointments\NotifyStaffOfOnlineBooking`). Ne ovisi o prekidaču za mail "Nova rezervacija". Termini koje unese osoblje ne zvone.
- **Promjene koje napravi netko drugi** (zahtjevi korisnika 17. i 18.12.2026.): djelatnik dobije obavijest na zvoncu kad netko drugi u adminu:
  - ručno upiše termin na njegovo ime ("Novi termin"),
  - premjesti njegov termin na drugo vrijeme ili lokaciju, i povlačenjem u kalendaru ("Termin je premješten", staro → novo vrijeme),
  - promijeni mu kraj termina ("Promijenjen kraj termina", stari → novi kraj),
  - klikne "Potvrdio dolazak", "Otkaži" (i grupno; bez razloga) ili "Vrati termin",
  - promijeni djelatnika: novi dobije "Preuzet termin" (… · prije: Ana), stari "Termin je prebačen drugom djelatniku" (… · sada: Ivo). Grupna "Promijeni djelatnika" šalje jednu zbirnu obavijest po osobi ("Preuzeto termina: 15", raspon datuma, link na popis termina); tko je izgubio samo jedan termin dobiva običnu obavijest.

  Obavijest sadrži tko je promijenio, datum i vrijeme, uslugu (i lokaciju) te link "Otvori"; nikad podatke pacijenta. Ne zvoni za vlastite promjene, bez prijavljenog korisnika (link pacijenta, zadaci), za "Vrati na …", spremanje bez promjene ni za neaktivne. Online rezervacije zvone tek po potvrdi pacijenta (gore). Kod: listener `App\Listeners\RingStaffBell` → `App\Actions\Appointments\NotifyStaffOfAppointmentChange`; eventi `AppointmentCreated`, `AppointmentMoved` (prethodni djelatnik i lokacija), `AppointmentEndChanged`, `AppointmentStatusChanged`. Kad pacijent sam potvrdi ili otkaže preko linka, djelatnik dobiva mail kao i dosad.
- Na zvoncu su nepročitane obavijesti podebljane, pročitane obične (CSS u `theme.css`, zahtjev korisnika 14.12.2026.).
- Tagovi: slobodan unos s prijedlozima postojećih; boja taga u postavkama. Krivo upisan tag briše se u Postavke → Tagovi (soft delete, vraća se filtrom "Obrisani zapisi"); "Vrijedi za" mijenja se samo dok tag nije ni na jednom zapisu (zahtjev korisnika 14.12.2026.).

## Padeži u natpisima
Filament slaže natpise iz naziva modela u nominativu ("Dodaj :label"). Zato:
- "Dodaj …" (gumb, naslov prozora i stranice) koristi akuzativ iz `App\Support\CroatianNoun` ("Dodaj lokaciju", "Dodaj korisnika"); prazna tablica genitiv množine ("Nema lokacija").
- Natpisi s imenom zapisa imaju dvotočku jer se imena ne dekliniraju: "Uredi: Centar", "Obriši: Centar", "Pregled: …" (`lang/vendor/filament-*`).
- Novi resource ili relation manager mora upisati svoj `modelLabel` i `pluralModelLabel` u `CroatianNoun` (test `CroatianCasesTest` to provjerava).

## Pretplata na kalendar (mobitel)
Odluka korisnika 04.12.2026.: ICS pretplata (ne Google API ni CalDAV).
- **Profil** (izbornik korisnika gore desno → Profil, `App\Filament\Pages\Auth\EditProfile`) → odjeljak "Pretplata na kalendar (mobitel)": "Napravi link" daje tajni link `/kalendar/{token}.ics` (64 hex znaka) s uputama za Google, iPhone i Outlook; "Napravi novi link" (uz potvrdu) poništava stari, "Isključi pretplatu" ga briše. U profilu je jer se postavlja jednom (zahtjev korisnika 04.12.2026.). Profil nema bočni izbornik, pa na vrhu ima gumb "Natrag na početnu" (Moj dan; zahtjev korisnika 14.12.2026.).
- Token: `User::regenerateCalendarFeed()`; u bazi SHA-256 (provjera) i šifrirana kopija (prikaz). Ne ide u activity log ni u `toArray()`.
- Sadržaj (`App\Services\Calendar\StaffCalendarFeed`): samo vlastiti termini, 30 dana unatrag do 90 unaprijed, bez otkazanih i isteklih. **Bez podataka o pacijentu** (Google/Apple dohvaćaju link sa svojih servera): naslov "Usluga · Lokacija", adresa lokacije, status i link na termin u adminu. "Čeka potvrdu" je `STATUS:TENTATIVE`.
- Ruta bez sesije, kolačića i CSRF-a, `throttle:60,1`, `Cache-Control: no-store`, `X-Robots-Tag: noindex`. Nepoznat, zamijenjen ili isključen token i neaktivan korisnik: 404.
- Osvježavanje određuje aplikacija na mobitelu: Apple i Outlook češće, **Google svakih 8–24 h**. Lokalno se ne može spojiti (Google ne vidi `localhost`): radi tek na produkciji.
