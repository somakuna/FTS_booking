# 13 — Odluke i otvorena pitanja

## Odluke (ADR, kratko)
| # | Odluka | Razlog |
|---|---|---|
| 1 | Vlastiti razvoj (Laravel + Filament) umjesto Easy!Appointments / Cal.com | više lokacija po danu, tagovi, komentari, statusi i šifriranje zahtijevali bi fork; Laravel je osnovni alat izvođača |
| 2 | vkurko/calendar umjesto FullCalendara | prikaz po resursima besplatan (MIT) |
| 3 | CipherSweet + blind index za PII | pretraga nad šifriranim podacima; Laravel `encrypted` ne omogućuje pretragu |
| 4 | Pretraga imena: prefiks od 3 znaka, bez "sadrži" | kompromis između upotrebljivosti i curenja informacija |
| 5 | Queue kroz scheduler (`--stop-when-empty`), bez supervisora | jednostavnije na Plesku, dovoljno za ovaj volumen |
| 6 | Predlošci kao markdown + `strtr` | nema izvršavanja koda iz baze |
| 7 | Nema permisija, ali puni audit log | zahtjev klijenta; odgovornost kroz trag promjena |
| 8 | Online verifikacija linkom (ne OTP), samo otkazivanje (ne pomak) | MVP opseg |
| 9 | Pravila rezerviranja globalno + override po usluzi; prekidač na 3 razine | zahtjev klijenta |
| 10 | Dokumentacija u MD datotekama, ne MCP | manje tokena; vidi `README.md` |
| 11 | Admin ima vlastitu Filament temu (Vite, `resources/css/filament/admin/theme.css`) | stilovi kalendara (`guava/calendar`) traže Tailwind build; isti build treba i javni booking |
| 12 | `Model::preventLazyLoading()` izvan produkcije | N+1 upit u testovima baca grešku, pa svaki popis mora eager loadati |
| 13 | Svako polje ima tooltip (`->tip('Opis. Primjer: …')`), vrijeme je uvijek 24-satno | zahtjev klijenta: osoblje se mora snaći bez obuke; test `TooltipsAndExtrasTest` pada za polje bez tooltipa |
| 14 | GDPR izvoz je JSON, bez internih komentara | dovoljno za pravo na pristup; komentari ovise o otvorenom pitanju 3 |
| 15 | Tagovi se ne brišu, samo preimenuju i boje | pravilo "brisanje = soft delete", a spatie tags nema soft delete |
| 16 | Potvrda online rezervacije gumbom (POST na `/potvrda/{token}`), ne samim otvaranjem linka | Outlook Safe Links i slični skeneri otvaraju linkove iz maila i potvrdili bi svaku rezervaciju; dosljedno pravilu "akcije preko POST-a" |
| 17 | Manage token se izdaje ponovno pri verifikaciji | prvi mail s linkom za upravljanje je `booked`; token iz faze čekanja nikad nije poslan |
| 18 | Manage token se uz hash čuva i šifriran (`manage_token_encrypted`, APP_KEY) | podsjetnici, premještanje i ručni mailovi moraju imati link za otkazivanje; dump baze bez APP_KEY i dalje ne otkriva tokene, pretraga ide po hashu |
| 19 | Queue poslovi s mailovima su šifrirani (`ShouldBeEncrypted`) | tablica `jobs` bi inače sadržavala tijelo maila s osobnim podacima |
| 20 | Avatari u adminu su lokalni SVG s inicijalima (`App\Filament\InitialsAvatarProvider`), ne ui-avatars.com | imena djelatnika ne idu trećoj strani; CSP ne treba vanjski host za slike |
| 21 | Spominjanje osoblja u komentaru = Filament database notifications (zvonce), bez web pusha | zahtjev korisnika 03.12.2026.; bez novih paketa i vanjskih servisa; obavijest bez imena pacijenta i teksta komentara jer `notifications` nije šifrirana |
| 22 | Online rezervacija ide djelatniku kod kojeg je pacijent već bio (ako je slobodan), inače najmanje zauzetom (`staff_assignment = previous_staff`) | zahtjev korisnika 03.12.2026.; kontinuitet skrbi; pacijent i dalje ne bira djelatnika |
| 23 | `barryvdh/laravel-debugbar` kao dev paket; uključen samo kad je `APP_DEBUG=true` (`DEBUGBAR_ENABLED`), u testovima isključen, na produkciji se ne instalira (`composer install --no-dev`) | zahtjev korisnika 03.12.2026.; sprema podatke zahtjeva u `storage/debugbar` (može sadržavati dešifrirane podatke) pa ga lokalno koristiti samo s demo podacima |
| 24 | Redovni backup radi Plesk (inkrementalno, udaljeno spremište, `.env` isključen); `spatie/laravel-backup` ostaje samo za ručni backup baze | zahtjev korisnika 03.12.2026.; jedan sustav backupa umjesto dva; ključevi ne smiju biti u istom backupu kao baza |

Nove odluke dodaj na kraj tablice.

## Otvorena pitanja (za klijenta)
1. **Bira li pacijent korisnika** (ljekarnika) ili sustav dodjeljuje automatski? Trenutno: automatski, prednost djelatniku kod kojeg je već bio (odluka 22).
2. Je li **datum rođenja** obavezan u javnoj formi? (Trenutno da — potreban za pouzdano prepoznavanje pacijenta.)
3. **Rok čuvanja** podataka (godine) i ulaze li interni komentari u GDPR izvoz.
4. Računa li se minimalna najava u **radnim danima** (vikend se ne broji)? Trenutno: stvarni sati.
5. **TTL verifikacije** online rezervacije (trenutno 60 min).
6. SMTP provider i domena slanja.
7. Domena aplikacije, logo, tekst privole i URL politike privatnosti.
8. Zadani tekstovi mailova (seeder ima nacrt; klijent odobrava).
9. **Push obavijesti osoblju** — spominjanje u komentaru je riješeno zvoncem (odluka 21). Otvoreno: obavijest za novu online rezervaciju i otkazivanje od pacijenta, te web push (mobitel); vidi prijedlog ispod.
10. "Sutra — nisu potvrdili dolazak" na "Moj dan" prikazuje termine **svih** djelatnika (netko ih zove). Treba li samo vlastite?

### Prijedlog: obavijesti osoblju (za razradu, nije implementirano)
- **Kanali:** (a) Filament database notifications — zvonce u adminu, bez vanjskih servisa; (b) Web Push (VAPID, service worker) — obavijest i kad admin nije otvoren, radi u Chromeu/Edgeu/Firefoxu i na Androidu, na iPhoneu samo ako je admin dodan na početni zaslon (PWA); (c) postojeći mailovi (`notify_*` postavke korisnika).
- **Događaji:** nova online rezervacija (nakon verifikacije), otkazivanje od pacijenta, spominjanje `@ime` u internom komentaru.
- **Privatnost:** tekst push obavijesti ide preko Googleovih/Mozillinih/Appleovih servera — bez imena pacijenta i bez sadržaja komentara (npr. "Nova rezervacija: 03.03. 09:30, Centar"; "Ana vas je spomenula u komentaru"), detalji tek nakon prijave.
- **Paketi:** (a) ne traži ništa novo; (b) traži `laravel-notification-channels/webpush` (upis ovdje prije uvođenja).
- **Prijedlog redoslijeda:** prvo (a) uz Fazu 6, (b) kasnije ako se zvonce pokaže nedovoljnim.
