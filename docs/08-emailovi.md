# 08 — Emailovi i predlošci

## Događaji (`MailEvent`)
| Event | Primatelj | Okidač |
|---|---|---|
| `verification` | pacijent | online rezervacija (link za potvrdu) |
| `booked` | pacijent | verificiran online termin, ručni unos s "pošalji potvrdu" ili ručna potvrda rezervacije s "pošalji mail" |
| `new_booking_staff` | korisnik | novi online termin (ako `notify_new_booking`) |
| `reminder` | pacijent | `offset_minutes` prije početka (više predložaka = više podsjetnika) |
| `patient_confirmed_staff` | korisnik | pacijent potvrdio dolazak preko linka |
| `cancelled_by_patient` | pacijent | otkazivanje preko linka |
| `cancelled_by_patient_staff` | korisnik | isto (ako `notify_cancellation`) |
| `cancelled_by_clinic` | pacijent | admin otkazao s "obavijesti pacijenta" |
| `moved` | pacijent | admin premjestio s "obavijesti pacijenta" |
| `followup_booked` | pacijent | zakazana kontrola |
| `daily_agenda` | korisnik | svaki dan u `daily_agenda_time` (ako `notify_daily_agenda` i ima termina) |
| `manual` | pacijent | ručno slanje iz termina (npr. "Molimo nazovite nas") |

Seeder kreira zadani predložak za svaki event (i dva podsjetnika: 48 h i 24 h, drugi neaktivan).

## Odabir predloška (`TemplateResolver`)
Za event (i offset kod podsjetnika) uzima se najspecifičniji aktivni predložak:
usluga + lokacija → usluga → lokacija → globalni. Ako aktivnog predloška nema, mail se ne šalje i to se bilježi u mail log kao `skipped`.

## Varijable
`{ime}` `{prezime}` `{datum}` (d.m.Y) `{vrijeme}` (H:i) `{dan}` (ponedjeljak…) `{usluga}` `{trajanje}` (trajanje termina, i ručno promijenjeno) `{upute_usluge}` `{lokacija}` `{adresa}` `{karta}` `{upute_dolazak}` `{sto_ponijeti}` `{telefon_lokacije}` `{lijecnik}` `{link_potvrda_rezervacije}` `{link_termin}` `{rok_otkazivanja}` `{potvrda_dolaska}` `{ustanova}` `{telefon_ustanove}`
Za `daily_agenda`: `{agenda}` (generirana tablica termina) i `{datum}`.

## Renderiranje (`TemplateRenderer`)
1. Vrijednosti varijabli se escapeaju (HTML + markdown kontrolni znakovi). Novi red u upisanom tekstu (npr. "Što ponijeti" lokacije) ostaje novi red, prazan red novi odlomak; razmaci na početku reda se brišu (zahtjev korisnika 14.12.2026.).
2. Zamjena `strtr()` — **bez Bladea, eval-a ili include-a**.
3. Markdown → HTML preko Laravelovog `Markdown` mail layouta (logo i podaci ustanove u headeru/footeru).
4. Nepoznata varijabla ostaje vidljiva u pregledu u adminu (upozorenje), a pri slanju se zamjenjuje praznim stringom.
5. Naslov: samo datum, vrijeme i naziv ustanove — bez imena pacijenta.

Mail `booked` i `moved` imaju `.ics` privitak (bez imena pacijenta u opisu).

## Slanje
- Svi mailovi idu kroz queue (`AppointmentMailer` → `Mailable` → `ShouldQueue`), 3 pokušaja s backoffom 1/5/15 min.
- `mail_logs` zapis nastaje kao `queued`, ažurira se na `sent`/`failed` (event listeneri `MessageSent` / job `failed()`).
- **Podsjetnici:** `booking:send-reminders` svakih 5 minuta: za svaki aktivni `reminder` predložak traži termine statusa `booked` ili `patient_confirmed` gdje je `starts_at − offset ≤ now < starts_at`, a nema zapisa u `sent_reminders`. Insert u `sent_reminders` ide prije dispatcha (unique ključ sprječava dupli mail).
- Termin unesen kasnije od offseta ne dobiva taj podsjetnik (provjera `created_at < starts_at − offset`).

## Admin
Editor predloška prikazuje popis varijabli, pregled renderiran na zadnjem stvarnom ili testnom terminu i gumb "Pošalji testni mail" na email prijavljenog korisnika.

## Implementacija (Faza 6)
- Zadani predlošci dolaze migracijom (`EmailTemplateSeeder`, idempotentno — postojeće ne dira). Neaktivni na početku: podsjetnik 24 h i "Pacijent potvrdio dolazak" (djelatniku).
- `TemplateRenderer`: vrijednost → `e()` → backslash ispred markdown znakova → `strtr()` → CommonMark (`html_input: escape`, bez `javascript:` linkova) → fiksni layout `resources/views/mail/layout.blade.php`. Tekstualna verzija zadržava adrese linkova. `{agenda}` je jedina "sirova" varijabla (gradi je kod iz escapeanih vrijednosti). Dodana varijabla `{razlog_otkazivanja}`.
- Naslov: zamjenjuju se samo `{datum}`, `{vrijeme}`, `{dan}`, `{ustanova}`; sve ostalo se briše.
- `{potvrda_dolaska}` (gradi ga kod, s podebljanim dijelom): prije "Potvrda dolaska najranije" → "**Važno: dolazak trebate potvrditi.** To ćete moći od 27.02.2027. u 09:00 …"; nakon toga → "**Važno: molimo potvrdite dolazak na linku ispod.**"; već potvrđen → "Dolazak ste već potvrdili, hvala." Zadani predlošci s linkom na termin (rezerviran, kontrola, podsjetnici, premješten) ga imaju; migracija `2026_12_11_120000` zamijenila je samo neizmijenjene stare tekstove (zahtjev korisnika 11.12.2026.).
- Link se piše kao `[tekst]({link_termin})`. `{link_termin}` je dostupan u svakom mailu jer se manage token čuva i šifriran (`appointments.manage_token_encrypted`, APP_KEY; pretraga i dalje po hashu) — odluka 18.
- `AppointmentMailer` → `TemplateMail` (queue, `ShouldBeEncrypted` jer tijelo sadrži osobne podatke, `afterCommit`, 3 pokušaja 1/5/15 min). `mail_logs`: `queued` → `sent` (`MarkMailSent` na `MessageSent`, preko zaglavlja `X-Mail-Log-Id`) ili `failed` (greška bez email adresa); bez predloška ili adrese `skipped`.
- Eventi → mailovi: `App\Listeners\SendAppointmentMails` (nakon commita). `notify_new_booking` / `notify_cancellation` korisnika se poštuju; "Pacijent potvrdio dolazak" ide djelatniku ako je predložak aktivan.
- `booking:daily-agenda` radi svakih 5 min i šalje jednom dnevno nakon `daily_agenda_time` (provjera u `mail_logs`), samo ako djelatnik ima termina. Pacijent u tablici je "Prezime I.".
- Admin: Postavke → Predlošci mailova (`/admin/predlosci-mailova`, pomak podsjetnika u satima), Mail log (`/admin/mail-log`, samo čitanje), "Poslani mailovi" na pacijentu i terminu, akcija "Pošalji mail" na terminu (predlošci vrste `manual`).
- Anonimizacija briše adresu iz `mail_logs`.
- Lokalno `MAIL_MAILER=array` (ne `log`: log bi zapisao tijelo maila s osobnim podacima); za pregled mailova koristi Mailpit.
