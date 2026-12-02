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

Nove odluke dodaj na kraj tablice.

## Otvorena pitanja (za klijenta)
1. **Bira li pacijent korisnika** (ljekarnika) ili sustav dodjeljuje automatski? Trenutno: automatski (`least_busy`).
2. Je li **datum rođenja** obavezan u javnoj formi? (Trenutno da — potreban za pouzdano prepoznavanje pacijenta.)
3. **Rok čuvanja** podataka (godine) i ulaze li interni komentari u GDPR izvoz.
4. Računa li se minimalna najava u **radnim danima** (vikend se ne broji)? Trenutno: stvarni sati.
5. **TTL verifikacije** online rezervacije (trenutno 60 min).
6. SMTP provider i domena slanja.
7. Domena aplikacije, logo, tekst privole i URL politike privatnosti.
8. Zadani tekstovi mailova (seeder ima nacrt; klijent odobrava).
