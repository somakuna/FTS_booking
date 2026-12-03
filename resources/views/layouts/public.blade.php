<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light">
    <title>{{ $title ?? __('booking.title') }} · {{ app(\App\Settings\ClinicSettings::class)->name }}</title>
    @vite(['resources/css/app.css'])
    @if (app()->isProduction() || filled(config('services.turnstile.secret')))
        {{-- Explicit rendering: the widget appears only in step 5, after Livewire
             replaced the page content, which implicit rendering never sees. --}}
        <script>
            window.turnstileReady = new Promise((resolve) => { window.onTurnstileLoad = resolve; });
            window.bookingTurnstile = (el, wire) => {
                let id = null;
                window.turnstileReady.then(() => {
                    id = window.turnstile.render(el, {
                        sitekey: el.dataset.sitekey,
                        language: 'hr',
                        callback: (token) => { wire.turnstile = token; },
                        'expired-callback': () => { wire.turnstile = ''; },
                        'timeout-callback': () => { wire.turnstile = ''; window.turnstile.reset(id); },
                        'error-callback': () => { wire.turnstile = ''; },
                    });
                });
                // A token is single-use: after a failed check the widget needs a new one.
                window.addEventListener('turnstile-reset', () => {
                    wire.turnstile = '';
                    if (id !== null && el.isConnected) window.turnstile.reset(id);
                });
            };
        </script>
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=onTurnstileLoad" async defer></script>
    @endif
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
            <a href="{{ route('booking') }}" class="text-lg font-semibold text-emerald-800 dark:text-emerald-300">
                {{ app(\App\Settings\ClinicSettings::class)->name }}
            </a>
            @if ($phone = app(\App\Settings\ClinicSettings::class)->phone)
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="text-sm text-slate-600 hover:text-emerald-700 dark:text-slate-300">{{ $phone }}</a>
            @endif
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-8">
        {{ $slot }}
    </main>

    @if ($privacy = app(\App\Settings\ClinicSettings::class)->privacy_policy_url)
        <footer class="mx-auto max-w-3xl px-4 pb-8 text-sm text-slate-500">
            <a href="{{ $privacy }}" target="_blank" rel="noopener" class="underline hover:text-emerald-700">{{ __('booking.details.privacy_policy') }}</a>
        </footer>
    @endif
</body>
</html>
