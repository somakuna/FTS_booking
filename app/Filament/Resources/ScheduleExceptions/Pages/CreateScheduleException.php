<?php

namespace App\Filament\Resources\ScheduleExceptions\Pages;

use App\Filament\Concerns\HasCroatianCreateTitle;
use App\Filament\Resources\ScheduleExceptions\Pages\Concerns\HandlesClosureConflicts;
use App\Filament\Resources\ScheduleExceptions\ScheduleExceptionResource;
use App\Models\ScheduleException;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Several people picked at once → one exception each, so availability and
 * editing stay per person (user request 14.12.2026.); none = everyone.
 */
class CreateScheduleException extends CreateRecord
{
    use HandlesClosureConflicts;
    use HasCroatianCreateTitle;

    protected static string $resource = ScheduleExceptionResource::class;

    /** @var Collection<int, ScheduleException> */
    private Collection $created;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $userIds = array_values(array_filter((array) ($data['user_ids'] ?? [])));
        unset($data['user_ids']);

        $this->created = DB::transaction(fn () => collect($userIds === [] ? [null] : $userIds)
            ->map(fn (mixed $userId) => ScheduleException::query()->create([...$data, 'user_id' => $userId])));

        return $this->created->first();
    }

    protected function afterCreate(): void
    {
        $this->created->each(fn (ScheduleException $exception) => $this->notifyClosureConflicts(
            $exception,
            $this->created->count() > 1 ? $exception->user?->name : null,
        ));
    }

    protected function getRedirectUrl(): string
    {
        return $this->created->count() > 1
            ? static::getResource()::getUrl('index')
            : parent::getRedirectUrl();
    }
}
