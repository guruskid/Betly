@php
    $code = $code ?? 500;
    $title = $title ?? 'Error — Betly';
    $heading = $heading ?? 'Something went wrong.';
    $message = $message ?? 'Please try again in a moment.';
    $actionUrl = $actionUrl ?? url('/');
    $actionLabel = $actionLabel ?? 'Return home';
    $secondaryUrl = $secondaryUrl ?? null;
    $secondaryLabel = $secondaryLabel ?? null;
@endphp

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preload" as="style" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>
<body class="min-h-screen bg-ink-950 text-slate-100">
    <div class="shell flex min-h-screen flex-col items-center justify-center py-20 text-center">
        <a href="{{ url('/') }}" class="inline-flex items-center gap-2">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-electric-400 to-electric-600 font-display text-[18px] font-bold text-ink-950">B</span>
            <span class="font-display text-[21px] font-bold text-white">Betly</span>
        </a>

        <p class="mt-10 font-display text-6xl font-bold text-gradient-green">{{ $code }}</p>
        <h1 class="mt-4 max-w-xl font-display text-[25px] font-bold text-white">{{ $heading }}</h1>
        <p class="mt-2 max-w-md text-sm leading-relaxed text-slate-400">{{ $message }}</p>

        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="{{ $actionUrl }}" class="btn-primary btn-sm">{{ $actionLabel }}</a>
            @if ($secondaryUrl && $secondaryLabel)
                <a href="{{ $secondaryUrl }}" class="btn-secondary btn-sm">{{ $secondaryLabel }}</a>
            @endif
        </div>

        <p class="mt-8 text-[10px] text-slate-600">Betly · Analytical probabilities, not guarantees.</p>
    </div>
</body>
</html>
