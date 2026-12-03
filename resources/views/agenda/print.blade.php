<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <title>Agenda {{ $from->format('d.m.Y.') }}@if (! $from->isSameDay($until)) – {{ $until->format('d.m.Y.') }}@endif</title>
    <style>
        * { box-sizing: border-box; }
        body { font: 12px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #111; margin: 24px; }
        header { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2px solid #047857; margin-bottom: 12px; }
        h1 { font-size: 18px; margin: 0 0 6px; }
        h2 { font-size: 14px; margin: 18px 0 6px; color: #047857; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 4px 6px; border-bottom: 1px solid #ddd; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; color: #555; }
        .time { white-space: nowrap; width: 90px; }
        .muted { color: #666; }
        .empty { padding: 24px 0; color: #666; }
        .toolbar { margin-bottom: 16px; }
        .toolbar button { font: inherit; padding: 6px 14px; border: 1px solid #047857; background: #047857; color: #fff; border-radius: 6px; cursor: pointer; }
        @media print {
            body { margin: 0; }
            .toolbar { display: none; }
            h2 { break-after: avoid; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Ispiši</button></div>

    <header>
        <h1>Agenda · {{ $from->format('d.m.Y.') }}@if (! $from->isSameDay($until)) – {{ $until->format('d.m.Y.') }}@endif</h1>
        <span class="muted">{{ $clinic }}</span>
    </header>

    @forelse ($days as $day => $appointments)
        <h2>{{ $day }}</h2>
        <table>
            <thead>
                <tr>
                    <th>Vrijeme</th>
                    <th>Pacijent</th>
                    <th>Telefon</th>
                    <th>Usluga</th>
                    <th>Lokacija</th>
                    <th>Djelatnik</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($appointments as $a)
                    <tr>
                        <td class="time">{{ $a->starts_at->setTimezone($tz)->format('H:i') }}–{{ $a->ends_at->setTimezone($tz)->format('H:i') }}</td>
                        <td>{{ $a->patient?->full_name }}</td>
                        <td>{{ $a->patient?->phone }}</td>
                        <td>{{ $a->service?->name }}</td>
                        <td>{{ $a->location?->name }}</td>
                        <td>{{ $a->user?->name }}</td>
                        <td>{{ $a->status->getLabel() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="empty">Nema termina u odabranom razdoblju.</p>
    @endforelse
</body>
</html>
