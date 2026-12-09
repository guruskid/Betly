<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Service unavailable — Betly</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preload" as="style" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <script type="module" src="{{ asset('assets/app.js') }}"></script>
</head>
<body class="min-h-screen bg-ink-950 text-slate-100">
    <div class="shell flex min-h-screen flex-col items-center justify-center py-20 text-center">
        <a href="{{ route('home') }}" class="inline-flex items-center gap-2">
            <span class="grid h-10 w-10 place-items-center rounded-xl bg-gradient-to-br from-electric-400 to-electric-600 font-display text-[18px] font-bold text-ink-950">P</span>
            <span class="font-display text-[21px] font-bold text-white">betly</span>
        </a>
        <p class="mt-10 font-display text-6xl font-bold text-gradient-green">500</p>
        <h1 class="mt-4 font-display text-[25px] font-bold text-white">Something broke on our side.</h1>
        <p class="mt-2 max-w-md text-sm leading-relaxed text-slate-400">The error has been logged. Please try again. If it persists, the AI engine or database may be temporarily unavailable.</p>
        <a href="{{ url('/') }}" class="btn-primary btn-sm mt-6">Return home</a>
        <p class="mt-8 text-[10px] text-slate-600">Betly · Analytical probabilities, not guarantees.</p>
    </div>
</body>
</html>
