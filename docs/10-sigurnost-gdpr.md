# 10 — Sigurnost i GDPR

Dolazak u farmakoterapijsko savjetovalište je zdravstveni podatak (posebna kategorija, čl. 9 GDPR). Iz toga slijedi:

## Podaci
- PII pacijenta šifriran CipherSweetom; komentari i dodatna polja Laravelovim `encrypted` castom (APP_KEY).
- Minimalni skup podataka: ime, prezime, email, telefon, datum rođenja. Ne dodavati OIB/MBO bez odluke u `13-odluke.md`.
- Rok čuvanja i anonimizacija: `07-pacijenti.md`.
- Hosting u EU; DPA sa SMTP providerom i providerom offsite backupa.

## Aplikacija
- HTTPS svugdje (Let's Encrypt u Plesku), `SESSION_SECURE_COOKIE=true`, HSTS.
- Admin login: rate limit (5 pokušaja/min), jake lozinke (`Password::min(12)->uncompromised()`), MFA opcionalna.
- Nema PII u: logovima (`LOG_LEVEL=warning` u produkciji, ne logirati request body), activity logu (samo nazivi polja), URL-ovima, naslovima mailova.
- Tokeni samo kao SHA-256 hash; akcije preko POST-a.
- Javna stranica ne otkriva postoji li pacijent.
- Content Security Policy osnovna (bez inline skripti osim Livewirea/Turnstilea).
- `APP_DEBUG=false` u produkciji.

## Ključevi
`APP_KEY` i `CIPHERSWEET_KEY` — gubitak znači trajni gubitak šifriranih podataka. Postupak: `odrzavanje/04-backup-i-kljucevi.md`.

## Što šifriranje ne rješava
Štiti od curenja dumpa baze, backupa i SQL injectiona koji čita tablice. Ne štiti od kompromitacije servera (ključevi su u `.env`). Zato: ažuran sustav, ograničen SSH (ključevi, bez root logina), fail2ban (Plesk), redovni updatei.

## Za klijenta (nije kod)
Tekst privole, politika privatnosti, evidencija obrade, ugovor o obradi između izvođača i ustanove — priprema klijent/DPO.
