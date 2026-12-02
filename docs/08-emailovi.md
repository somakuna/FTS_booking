# 08 — Emailovi i predlošci

## Događaji (`MailEvent`)
| Event | Primatelj | Okidač |
|---|---|---|
| `verification` | pacijent | online rezervacija (link za potvrdu) |
| `booked` | pacijent | verificiran online termin ili ručni unos s "pošalji potvrdu" |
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
`{ime}` `{prezime}` `{datum}` (d.m.Y) `{vrijeme}` (H:i) `{dan}` (ponedjeljak…) `{usluga}` `{trajanje}` `{upute_usluge}` `{lokacija}` `{adresa}` `{karta}` `{upute_dolazak}` `{sto_ponijeti}` `{telefon_lokacije}` `{lijecnik}` `{link_potvrda_rezervacije}` `{link_termin}` `{rok_otkazivanja}` `{ustanova}` `{telefon_ustanove}`
Za `daily_agenda`: `{agenda}` (generirana tablica termina) i `{datum}`.

## Renderiranje (`TemplateRenderer`)
1. Vrijednosti varijabli se escapeaju (HTML + markdown kontrolni znakovi).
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
