<?php

namespace App\Actions\Comments;

use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\Patients\PatientResource;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\Patient;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Staff tagged in an internal comment get an admin notification (bell,
 * docs/06-admin.md → Komentari). Only newly tagged users are notified, the
 * author never. The notification is stored unencrypted in `notifications`,
 * so it carries no patient name and no comment text (CLAUDE.md rule 7):
 * who wrote, on what (appointment date/time or "pacijent"), and a link.
 */
final class NotifyMentions
{
    /**
     * @param  list<int|string>  $userIds  everyone tagged now (edit: the full list)
     * @return list<int> users notified now
     */
    public function __invoke(Comment $comment, array $userIds): array
    {
        $userIds = collect($userIds)->map(fn ($id) => (int) $id)->unique()->reject(fn (int $id) => $id === $comment->user_id)->values();
        $before = $comment->mentions()->pluck('users.id');

        $comment->mentions()->sync($userIds->mapWithKeys(fn (int $id) => [$id => ['created_at' => now()]])->all());

        $new = User::query()->whereKey($userIds->diff($before))->where('is_active', true)->get();

        if ($new->isEmpty()) {
            return [];
        }

        $comment->loadMissing(['author', 'commentable']);
        [$about, $url] = self::target($comment);

        $notification = Notification::make()
            ->title('Spomenuti ste u komentaru')
            ->body(trim(($comment->author?->name ?? 'Netko').' · '.$about))
            ->icon('heroicon-o-chat-bubble-left-ellipsis')
            ->actions([
                Action::make('open')->label('Otvori')->url($url)->markAsRead(),
            ]);

        foreach ($new as $user) {
            $notification->sendToDatabase($user);
        }

        return $new->pluck('id')->all();
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function target(Comment $comment): array
    {
        $record = $comment->commentable;

        return match (true) {
            $record instanceof Appointment => [
                'termin '.$record->starts_at->setTimezone(config('booking.timezone'))->format('d.m.Y. H:i'),
                AppointmentResource::getUrl('view', ['record' => $record]),
            ],
            $record instanceof Patient => [
                'pacijent #'.$record->id,
                PatientResource::getUrl('view', ['record' => $record]),
            ],
            default => ['', url('/admin')],
        };
    }
}
