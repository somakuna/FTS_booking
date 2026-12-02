<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title ?? __('booking.title') }} · {{ app(\App\Settings\ClinicSettings::class)->name }}</title>
    @vite(['resources/css/app.css'])
    @if (app()->isProduction() || filled(config('services.turnstile.key')))
        <x-turnstile.scripts />
    @endif
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
    <header class="border-b border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <div class="mx-auto flex max-w-3xl items-center justify-between px-4 py-4">
            <a href="{{ route('booking') }}" class="text-lg font-semibold text-cyan-800 dark:text-cyan-300">
                {{ app(\App\Settings\ClinicSettings::class)->name }}
            </a>
            @if ($phone = app(\App\Settings\ClinicSettings::class)->phone)
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $phone) }}" class="text-sm text-slate-600 hover:text-cyan-700 dark:text-slate-300">{{ $phone }}</a>
            @endif
        </div>
    </header>

    <main class="mx-auto max-w-3xl px-4 py-8">
        {{ $slot }}
    </main>

    @if ($privacy = app(\App\Settings\ClinicSettings::class)->privacy_policy_url)
        <footer class="mx-auto max-w-3xl px-4 pb-8 text-sm text-slate-500">
            <a href="{{ $privacy }}" target="_blank" rel="noopener" class="underline hover:text-cyan-700">{{ __('booking.details.privacy_policy') }}</a>
        </footer>
    @endif
</body>
</html>
