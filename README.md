# Booking — Farmakoterapijsko savjetovalište

Sustav za online naručivanje pacijenata na fizičke posjete, s internim administracijskim sučeljem za osoblje.

- **Za razvoj:** počni od `CLAUDE.md` (indeks + pravila), zatim `docs/12-plan.md`.
- **Za održavanje servera:** `docs/odrzavanje/`.

## Zašto Markdown, a ne MCP server
Dokumentacija je u običnim `.md` datotekama u repozitoriju:
- MCP server dodaje definicije alata u kontekst **svake** sesije, čak i kad nisu potrebne. MD datoteka se učitava samo kad je agent otvori.
- `CLAUDE.md` je namjerno kratak (učitava se automatski) i upućuje na **jednu** datoteku po zadatku.
- Datoteke su podijeljene po temi pa je svaka mala; nema ponavljanja sadržaja između njih.
- Ista dokumentacija služi ljudima (čitljiva na GitHubu/Giteau) i agentu.

MCP bi imao smisla tek za živo stanje (npr. upit nad bazom), a to ovdje nije potrebno.

## Struktura
```
CLAUDE.md                 indeks + pravila za AI agenta
docs/01..13-*.md          specifikacija
docs/odrzavanje/*.md      deploy, cron, mail, backup, ključevi, problemi, periodični zadaci
```
