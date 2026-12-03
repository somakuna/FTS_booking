<?php

use App\Support\CroatianDate;
use Carbon\CarbonImmutable;

it('names days in the nominative via Carbon (not "subotu")', function (string $date, string $name, string $full) {
    $day = CarbonImmutable::parse($date);

    expect(CroatianDate::dayName($day))->toBe($name)
        ->and(CroatianDate::dayAndDate($day))->toBe($full);
})->with([
    ['2026-12-05', 'subota', 'Subota, 05.12.2026.'],
    ['2026-12-06', 'nedjelja', 'Nedjelja, 06.12.2026.'],
    ['2026-12-03', 'četvrtak', 'Četvrtak, 03.12.2026.'],
    ['2026-12-02', 'srijeda', 'Srijeda, 02.12.2026.'],
]);
