# Održavanje 06 — Periodični zadaci

## Tjedno (5 min)
- [ ] Mail log: ima li `failed` u zadnjih 7 dana?
- [ ] `php artisan queue:failed` — prazno?
- [ ] Plesk backup — zadnji uspješan nije stariji od 1 dana, nema maila o grešci?

## Mjesečno (30 min)
- [ ] `composer audit` — sigurnosne ranjivosti paketa.
- [ ] `composer outdated --direct` — minor/patch updatei: lokalno `composer update`, `php artisan test`, deploy.
- [ ] Plesk updatei i OS updatei (Plesk → Tools & Settings → Updates).
- [ ] Provjeri da je `patients:purge-expired` prošao (activity log / output).
- [ ] Disk: `df -h`, veličina baze i `storage/logs`.

## Kvartalno (1 h)
- [ ] **Test restorea backupa** (`04-backup-i-kljucevi.md`) — upiši datum u dnevnik ispod.
- [ ] Pregled korisnika: deaktiviraj one koji više ne rade.
- [ ] Provjeri da su ključevi u password manageru i da odgovaraju produkciji (usporedi zadnjih 6 znakova).
- [ ] PHP verzija još ima sigurnosnu podršku?

## Godišnje (studeni)
- [ ] Nakon automatskog `holidays:sync --next-year` (1. studenog): u adminu **ručno provjeri blagdane sljedeće godine** prema Zakonu o blagdanima, spomendanima i neradnim danima u RH (pomični: Uskrs, Uskrsni ponedjeljak, Tijelovo). Klijentu pošalji popis na potvrdu (radi li se možda neki blagdan).
- [ ] Rasporedi s `valid_until` u sljedećoj godini — trebaju li novi?
- [ ] Major verzije Laravela / Filamenta / PHP-a: planiraj upgrade (lokalno + testovi + staging).
- [ ] Pregled roka čuvanja i GDPR postavki s klijentom.
- [ ] Obnovi DPA/ugovore ako ističu.

SSL (Let's Encrypt) se obnavlja automatski u Plesku — provjeri samo ako stigne upozorenje.

## Dnevnik
| Datum | Zadatak | Napomena |
|---|---|---|
| | Test restorea | |
| | Provjera blagdana 2028 | |
