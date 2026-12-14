<?php

namespace App\Models;

use App\Casts\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A note for one day, shown to everyone on the calendars (user request
 * 14.12.2026., docs/06-admin.md → Bilješka dana). One per date; an empty
 * text deletes it (soft delete), writing again restores it.
 *
 * @property CarbonImmutable $date
 * @property string $body
 */
class DayNote extends Model
{
    use SoftDeletes;

    protected $fillable = ['date', 'body', 'user_id'];

    protected function casts(): array
    {
        return [
            'date' => LocalDate::class,
            'body' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function forDate(string $date): ?self
    {
        return self::query()->where('date', $date)->first();
    }

    /** Saves the day's note, or deletes it when the text is empty. */
    public static function put(string $date, ?string $body, ?int $userId): ?self
    {
        $body = trim((string) $body);
        $note = self::withTrashed()->where('date', $date)->first();

        if ($body === '') {
            $note?->delete();

            return null;
        }

        $note ??= new self(['date' => $date]);
        $note->fill(['body' => $body, 'user_id' => $userId]);
        $note->deleted_at = null;
        $note->save();

        return $note;
    }
}
