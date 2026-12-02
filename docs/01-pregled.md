# 01 — Pregled

## Svrha
Pacijenti se sami naručuju na fizičke posjete savjetovalištu preko javne stranice. Osoblje (ljekarnici/liječnici, u kodu `User`) vidi i upravlja terminima, unosi telefonske narudžbe, bilježi potvrde i dolaske.

## Akteri
- **Pacijent** — nema račun. Rezervira, potvrđuje email, potvrđuje dolazak ili otkazuje preko linka iz maila.
- **Korisnik (osoblje)** — prijava u `/admin`. Svi korisnici imaju ista prava (nema uloga ni permisija).

## Opseg (MVP)
- Više korisnika, više lokacija; korisnik radi na različitim lokacijama po danima.
- Tjedni raspored po korisniku i lokaciji, s periodima valjanosti.
- Iznimke: neradni dani za sve (blagdani), za lokaciju ili za pojedinog korisnika; iznimni radni dani.
- Usluge (npr. prvo savjetovanje, kontrolno) s trajanjem, bufferima i vlastitim pravilima rezerviranja.
- Pravila rezerviranja: korak početka termina, minimalna najava za rezervaciju i otkazivanje, maksimalni horizont — globalno, s nadjačavanjem po usluzi.
- Prekidač online bookinga: globalno / po lokaciji / po korisniku, s periodom pauze i porukom.
- Javni booking s dodatnim poljima (kućice, tekst, izbor), verifikacijom emaila i Turnstileom.
- Ručni unos termina (telefon, osobno) uz odabir korisnika.
- Pregledi: zajednički kalendar, kalendar po resursima (stupac po korisniku), osobni kalendar, agenda, "Moj dan".
- Statusi: pacijent potvrdio dolazak, došao, završen, nije došao, otkazano.
- Tagovi i interni komentari (na terminima i pacijentima).
- Email obavijesti iz uređivih predložaka, podsjetnici s linkom za potvrdu/otkazivanje.
- Šifrirani podaci pacijenata s pretragom (ime, prezime, email, telefon, datum rođenja), otkrivanje i spajanje duplikata.
- Audit log svih promjena.

## Izvan opsega (namjerno)
- Upload datoteka.
- SMS (model ostaje proširiv).
- Integracija s Morbusom.
- Obavezna 2FA (dostupna kao opcija po korisniku).
- Uloge i permisije.
- Online/video sastanci, plaćanje.
- OTP verifikacija, samostalni pomak termina od strane pacijenta, skrivene usluge, ponavljajući termini, import pacijenata.

## Rječnik
| Pojam | Značenje | Kod |
|---|---|---|
| Korisnik / osoblje | osoba koja prima pacijente i koristi admin | `User` |
| Lokacija | fizička ambulanta | `Location` |
| Usluga | vrsta posjete s trajanjem | `Service` |
| Termin | rezervacija pacijenta | `Appointment` |
| Raspored | redovno tjedno radno vrijeme korisnika na lokaciji | `WorkSchedule` |
| Iznimka | neradni ili iznimno radni period | `ScheduleException` |
| Blokirano vrijeme | termin + buffer prije + buffer poslije | `blocked_from` / `blocked_until` |
| Pravila rezerviranja | korak, najave, horizont | `BookingPolicy` |
| Blind index | deterministički HMAC za pretragu šifriranih polja | CipherSweet |
