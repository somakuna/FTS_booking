# 07 — Pacijenti: šifriranje, pretraga, duplikati, GDPR

## Zašto ne Laravelov `encrypted` cast
Koristi nasumični IV pa ista vrijednost daje različit zapis — `WHERE`/`LIKE` ne rade. Zato se koristi **CipherSweet** (`spatie/laravel-ciphersweet`) s blind indexima. Blind indexi su u tablici `blind_indexes` iz paketa.

## Normalizacija (prije indeksa)
- `NameNormalizer`: trim, više razmaka u jedan, mala slova (`mb_strtolower`), uklanjanje dijakritika (č, ć → c; š → s; ž → z; **đ → d**; ostalo preko `Normalizer::FORM_D` + uklanjanje combining znakova).
- `PhoneNormalizer`: samo znamenke; `00385…` i `+385…` → `385…`; vodeća `0` → `385` (pretpostavka HR broja).
- Email: trim + mala slova.
- Datum rođenja: `Y-m-d`.
Izvorne vrijednosti (s dijakriticima) se šifrirane čuvaju za prikaz.

## Konfiguracija
```php
public static function configureCipherSweet(EncryptedRow $row): void
{
    $row->addField('first_name')
        ->addBlindIndex('first_name', new BlindIndex('first_name_idx', [new NormalizeName], 16))
        ->addBlindIndex('first_name', new BlindIndex('first_name_prefix_idx', [new NormalizeName, new Prefix3], 12))
        ->addField('last_name')
        ->addBlindIndex('last_name', new BlindIndex('last_name_idx', [new NormalizeName], 16))
        ->addBlindIndex('last_name', new BlindIndex('last_name_prefix_idx', [new NormalizeName, new Prefix3], 12))
        ->addField('email')
        ->addBlindIndex('email', new BlindIndex('email_idx', [new NormalizeEmail], 32))
        ->addField('phone')
        ->addBlindIndex('phone', new BlindIndex('phone_idx', [new NormalizePhone], 32))
        ->addField('date_of_birth')
        ->addBlindIndex('date_of_birth', new BlindIndex('dob_idx', [], 32));
}
```
`NormalizeName`, `Prefix3`, `NormalizeEmail`, `NormalizePhone` implementiraju CipherSweetov `TransformationInterface`. Kratki indeksi (12–16 bita) namjerno daju lažne pogotke — to smanjuje curenje informacija; lažni pogoci se filtriraju nakon dešifriranja.

Implementacija:
- Sva PII polja su `addOptionalTextField`, jer anonimizacija ih postavlja na `null`.
- Datum rođenja se sprema kao `Y-m-d`; mutator prihvaća i `d.m.Y`. U adminu se datum rođenja upisuje (tekst s maskom `dd.mm.gggg.`, točke se dodaju same; prikaz `04.05.1980.`, sprema se `Y-m-d`; zahtjev korisnika 14.12.2026.), na javnoj stranici `<input type="date">`; od 01.01.1900. do danas.
- Blind indexi koriste spori hash (Argon2id): u produkciji je to oko 0,4 s za spremanje pacijenta i oko 55 ms po tokenu pretrage. Testovi koriste brzi hash (`config('booking.fast_blind_index')`). Promjena tog prekidača na živom sustavu traži `patients:reindex`.
- Prefiks indeks pokriva cijelo ime ("Horvat Kovačić" → "hor"), pa "kov" takvo prezime ne nalazi.
- `CreateAppointment` ažurira `last_activity_at` običnim upitom, jer bi spremanje modela ponovno šifriralo i hashiralo sva polja.
- Audit log za PII bilježi samo naziv polja (`[redacted]`).

## Pretraga (`PatientSearch::search(string $q, int $limit = 50)`)
1. Prepoznaj vrstu upita:
   - sadrži `@` → email, točno (`email_idx`);
   - nakon `PhoneNormalizer` ≥ 6 znamenki i bez slova → telefon, točno (`phone_idx`);
   - format `d.m.yyyy` / `yyyy-mm-dd` → datum rođenja (`dob_idx`);
   - inače → imena.
2. **Imena:** razbij na tokene; svaki token mora imati ≥ 3 znaka (kraći se ignoriraju; ako nijedan nema 3, vrati prazno s porukom).
   Za svaki token: kandidati = `first_name_prefix_idx = H(token)` ILI `last_name_prefix_idx = H(token)`. Presjek kandidata po svim tokenima.
3. Dešifriraj kandidate, normaliziraj i zadrži samo one gdje **svaki** token prefiksira ime ili prezime ("marko horvat" = "horvat marko").
4. Sortiraj u PHP-u (prezime, ime), primijeni limit. Isključi `merged_into_id IS NOT NULL` i anonimizirane.

Filament: tablica Pacijenti koristi vlastiti query (`whereKey($ids)`) umjesto `->searchable()`; isto za globalnu pretragu (`getGlobalSearchResults`) i autocomplete u formi termina.

## Drugačiji kontakt (online rezervacija)
Kad se online rezervacija veže na postojećeg pacijenta (`05-javni-booking.md`), a mail ili telefon se razlikuju, karton se **ne mijenja**. Razlika čeka na **pacijentu** (ne na terminu, zahtjev korisnika 05.12.2026.):
- `pending_email` / `pending_phone` (šifrirano; samo polja koja se razlikuju), tag pacijenta `provjeri-kontakt` (`Patient::CHECK_CONTACT_TAG`) i jedan komentar na pacijentu s terminom i novim kontaktom (`Patient::notePendingContact`).
- Isti kontakt ponovno: ništa novo (ni komentar ni tag). Drugačiji novi kontakt zamjenjuje onaj na čekanju i dodaje komentar.
- Na pacijentu: upozorenje (Callout) i akcija **"Provjeri kontakt"** — označena polja se preuzimaju u karton, ništa označeno = zadrži postojeći; u oba slučaja polja na čekanju i tag se brišu (`Patient::resolvePendingContact`).
- Ručna izmjena maila ili telefona u "Uredi" također zatvara kontakt na čekanju. Na detaljima termina vide se "Tagovi pacijenta".
- Anonimizacija briše i polja na čekanju; GDPR izvoz ih sadrži (`novi_kontakt_neprovjeren`). Spajanje: kontakt na čekanju duplikata prelazi na glavni zapis (ako ovaj nema svoj); tag bez kontakta na čekanju se skida.
- Prije preuzimanja osoblje provjerava s pacijentom (npr. poziv na broj iz kartona): online ga može upisati i netko tko zna datum rođenja i broj.

## Duplikati (`DuplicateFinder`)
Par je mogući duplikat ako dijeli: `phone_idx`, ili `email_idx`, ili (`first_name_idx` + `last_name_idx` + `dob_idx`). Stranica "Mogući duplikati" prikazuje parove nakon dešifriranja i provjere; par se može označiti "nije duplikat" (tablica `patient_not_duplicates`).

## Spajanje (`MergePatients`)
Odabiru se glavni zapis i vrijednost svakog polja. Termini, komentari i tagovi prelaze na glavni zapis; drugi dobiva `merged_into_id` i soft delete. Bilježi se u activity log (bez PII).

Implementacija: `App\Actions\Patients\MergePatients($primary, $duplicate, $choices)` — `$choices` po PII polju `primary`/`duplicate`; prazna vrijednost glavnog zapisa puni se iz duplikata. Privola: najranija, zadnja aktivnost: najnovija. Parovi "nije duplikat" s duplikatom se brišu. Na stranici "Mogući duplikati" gumb "Spoji" otvara akciju na pacijentu (`?action=merge&actionArguments[duplicate]=ID`).

## GDPR
Implementacija: izvoz `App\Services\Patients\PatientExport` (JSON, `pacijent-{id}.json`, bez komentara, bilježi se u activity log); brisanje `App\Actions\Patients\AnonymizePatient` (PII → null, blind indexi obrisani, `custom_fields` i `cancellation_reason` termina na null, komentari pacijenta i njegovih termina trajno obrisani, tagovi skinuti). Akcija u adminu traži upis "ANONIMIZIRAJ". Anonimizirani pacijent se ne može uređivati ni spajati.

- **Izvoz podataka** (pravo na pristup): JSON/PDF s podacima pacijenta, terminima i odgovorima iz dodatnih polja. Interni komentari prema odluci klijenta (otvoreno pitanje).
- **Rok čuvanja:** `patients:purge-expired` (mjesečno) anonimizira pacijente kojima je `last_activity_at` stariji od `retention_years`: šifrirana polja → `null`, blind indexi se brišu, `custom_fields` i komentari se brišu, termini ostaju radi statistike.
- **Brisanje na zahtjev:** ista anonimizacija, ručno iz admina, uz potvrdu.

Implementacija (Faza 7):
- `patients:purge-expired` (1. u mjesecu u 03:30; `--dry-run` samo broji): pacijenti kojima je `last_activity_at` (ili `created_at` ako je prazan) stariji od `retention_years`, **uključujući spojene duplikate** (soft deleted, još imaju PII). Pacijent s terminom nakon granice se preskače. Koristi `AnonymizePatient`; u activity log ide samo broj (`purge-expired`).
- `patients:reindex`: briše i ponovno računa blind indexe svih neanonimiziranih pacijenata (s progress barom; uz spori hash ~0,4 s po pacijentu).
