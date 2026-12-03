<?php

namespace App\Models;

use App\Models\Concerns\LogsChanges;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Internal comment on an appointment or a patient. The body is encrypted
 * (APP_KEY) and never written to the activity log.
 */
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory, LogsChanges, SoftDeletes;

    protected $fillable = ['body'];

    protected array $activityRedacted = ['body'];

    protected static function booted(): void
    {
        static::creating(function (Comment $comment) {
            $comment->user_id ??= auth()->id();
        });
    }

    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function commentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Staff notified about this comment.
     *
     * @return BelongsToMany<User, $this>
     */
    public function mentions(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'comment_mentions')->withPivot('created_at');
    }

    /**
     * Only the author edits a comment (authorship, not a permission —
     * docs/06-admin.md).
     */
    public function isEditableBy(?User $user): bool
    {
        return $user !== null && $this->user_id === $user->id;
    }
}
