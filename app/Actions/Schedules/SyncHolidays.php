<?php

namespace App\Actions\Schedules;

use App\Enums\ExceptionSource;
use App\Enums\ExceptionType;
use App\Models\ScheduleException;
use Illuminate\Support\Facades\DB;
use Yasumi\Holiday;
use Yasumi\Yasumi;

/**
 * Imports Croatian public holidays as closed days for everyone
 * (docs/04-dostupnost.md → Blagdani).
 *
 * Idempotent (key: source = holiday + date_from). Never touches manual
 * exceptions and never restores a holiday that was deleted by hand.
 */
class SyncHolidays
{
    /**
     * @return array{created: int, existing: int, deleted: int}
     */
    public function __invoke(int $year): array
    {
        $result = ['created' => 0, 'existing' => 0, 'deleted' => 0];

        $holidays = Yasumi::create('Croatia', $year, 'hr_HR');

        DB::transaction(function () use ($holidays, &$result) {
            /** @var Holiday $holiday */
            foreach ($holidays as $holiday) {
                if ($holiday->getType() !== Holiday::TYPE_OFFICIAL) {
                    continue;
                }

                $date = $holiday->format('Y-m-d');

                $existing = ScheduleException::withTrashed()
                    ->where('source', ExceptionSource::Holiday)
                    ->where('date_from', $date)
                    ->first();

                if ($existing) {
                    $result[$existing->trashed() ? 'deleted' : 'existing']++;

                    continue;
                }

                ScheduleException::create([
                    'user_id' => null,
                    'location_id' => null,
                    'type' => ExceptionType::Closed,
                    'date_from' => $date,
                    'date_until' => $date,
                    'reason' => $holiday->getName(),
                    'source' => ExceptionSource::Holiday,
                ]);

                $result['created']++;
            }
        });

        return $result;
    }
}
