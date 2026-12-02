# Održavanje 03 — Mail i isporučivost

## Provider
Transakcijski SMTP s EU podatkovnim centrom (npr. Brevo, Mailgun EU, Postmark). S providerom potpiši DPA.
Ne koristiti Pleskov lokalni mail za slanje — slabija isporučivost i reputacija IP-a.

## DNS na Cloudflareu (sve kao "DNS only", siva oblačica)
| Zapis | Vrijednost |
|---|---|
| SPF (TXT na domeni slanja) | `v=spf1 include:<provider> ~all` — samo **jedan** SPF zapis po domeni; ako već postoji, dodaj `include` u njega |
| DKIM | CNAME/TXT koje daje provider |
| DMARC (TXT `_dmarc`) | početno `v=DMARC1; p=none; rua=mailto:dmarc@DOMENA`; nakon 2–4 tjedna bez problema `p=quarantine` |
| Return-path / bounce | CNAME prema provideru, ako ga nudi |

Provjera nakon postavljanja: pošalji testni mail iz admina (Predlošci → Pošalji testni mail) na mail-tester.com; cilj ≥ 9/10.

## Praćenje
- Admin → **Mail log**: filtriraj `failed`. Greška je u stupcu `error`.
- Bounceove i spam prijave prati u sučelju providera.
- Ako provider blokira račun ili promijeni lozinku: ažuriraj `.env`, zatim `php artisan optimize` i `php artisan queue:restart`.

## Promjena providera
1. Novi provider: verifikacija domene, DKIM.
2. SPF: dodaj novi `include`, stari ostavi dok traje prijelaz.
3. `.env` (`MAIL_*`) → `optimize` → `queue:restart`.
4. Testni mail, provjera Mail loga 24 h.
5. Ukloni stari `include` i DKIM.
