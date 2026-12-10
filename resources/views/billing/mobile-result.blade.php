<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $successful ? 'Payment complete' : 'Payment cancelled' }} — Betly</title>
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
</head>
<body class="grid min-h-screen place-items-center bg-ink-950 px-6 text-center">
    <main class="w-full max-w-sm rounded-2xl border border-white/10 bg-white/[0.03] p-8">
        <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-slate-500">Betly billing</p>
        <h1 class="mt-3 font-display text-2xl font-bold text-white">
            {{ $successful ? 'Payment complete' : 'Payment cancelled' }}
        </h1>
        <p class="mt-3 text-sm leading-relaxed text-slate-400">
            @if ($successful)
                Return to the Betly app. Your plan is confirmed as soon as the payment gateway verifies the transaction.
            @else
                No plan was changed. You can close this page and choose another plan in the app.
            @endif
        </p>
        <a href="{{ route('pricing') }}" class="btn-primary btn-sm mt-6 inline-flex">Open Betly plans</a>
    </main>
</body>
</html>
