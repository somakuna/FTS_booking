{{--
    Comments as a chat: oldest on top, newest at the bottom. The outer box is
    flex-col-reverse, so it stays scrolled to the newest message without JS.
--}}
@php($me = auth()->id())
@php($tz = config('booking.timezone'))
<div class="flex max-h-[32rem] flex-col-reverse overflow-y-auto rounded-xl bg-gray-50 p-2 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
    <div class="space-y-1">
        @forelse ($this->comments as $comment)
            @php($own = $comment->user_id === $me)
            @php($mentionsMe = $comment->mentions->contains('id', $me))
            <div wire:key="comment-{{ $comment->id }}" @class([
                'group flex gap-3 rounded-lg px-2 py-2',
                'bg-amber-50 ring-1 ring-amber-200 dark:bg-amber-500/10 dark:ring-amber-500/30' => $mentionsMe,
                'hover:bg-white dark:hover:bg-white/5' => ! $mentionsMe,
            ])>
                @if ($comment->author)
                    <img src="{{ filament()->getUserAvatarUrl($comment->author) }}" alt="" class="mt-0.5 size-8 shrink-0 rounded-full">
                @else
                    <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-200 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">—</span>
                @endif

                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <span class="text-sm font-semibold text-gray-950 dark:text-white">{{ $comment->author?->name ?? 'Sustav' }}</span>
                        <time class="text-xs text-gray-500 dark:text-gray-400" datetime="{{ $comment->created_at->toIso8601String() }}">
                            {{ $comment->created_at->setTimezone($tz)->format('d.m.Y. H:i') }}
                        </time>
                        @if ($comment->updated_at && $comment->updated_at->gt($comment->created_at->addSeconds(5)))
                            <span class="text-xs text-gray-400">(uređeno)</span>
                        @endif
                        @if ($own)
                            <span class="ms-auto flex items-center gap-1 opacity-60 group-hover:opacity-100">
                                {{ ($this->editCommentAction)(['comment' => $comment->id]) }}
                                {{ ($this->deleteCommentAction)(['comment' => $comment->id]) }}
                            </span>
                        @endif
                    </div>

                    <p class="mt-0.5 whitespace-pre-line break-words text-sm text-gray-800 dark:text-gray-200">{{ $comment->body }}</p>

                    @if ($comment->mentions->isNotEmpty())
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach ($comment->mentions as $user)
                                <span @class([
                                    'rounded px-1.5 py-0.5 text-xs font-medium',
                                    'bg-amber-200 text-amber-900 dark:bg-amber-500/30 dark:text-amber-100' => $user->id === $me,
                                    'bg-primary-50 text-primary-700 dark:bg-primary-500/10 dark:text-primary-300' => $user->id !== $me,
                                ])>{{ '@'.$user->name }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <p class="px-2 py-6 text-center text-sm text-gray-500 dark:text-gray-400">Još nema komentara. Napišite prvi ispod.</p>
        @endforelse
    </div>
</div>

{{-- The thread replaces the relation manager's table, which normally renders the action modals: without this, "Uredi"/"Obriši" mount but no modal appears. --}}
<x-filament-actions::modals />
