<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#f5f7f4">
    <title>@yield('title', 'Sign in') · Betly</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preload" as="style" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/mobile.css') }}">
    @php
        $assetVersion = fn (string $path): string => asset($path).'?v='.(@filemtime(public_path($path)) ?: '1');
    @endphp
    <script type="module" src="{{ $assetVersion('assets/app.js') }}"></script>
    <script type="module" src="{{ $assetVersion('assets/ajax-nav.js') }}"></script>
</head>
<body data-layout="auth" class="min-h-screen bg-ink-950">
    <main class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
        <section class="hidden border-r border-white/[0.07] lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div>
                <x-brand />
                <div class="mt-24 max-w-md">
                    <p class="font-mono text-[9px] uppercase tracking-[0.18em] text-slate-500">Football intelligence</p>
                    <h1 class="mt-5 font-display text-[44px] font-bold leading-[1.04] tracking-[-0.02em] text-slate-100">
                        Read the game<br><span class="text-electric-300">before it happens.</span>
                    </h1>
                    <p class="mt-6 text-[13px] leading-[1.75] text-slate-500">
                        Probabilities from a Dixon–Coles goal model, calibrated with XGBoost across every supported market. Transparent, explainable, and never presented as a guarantee.
                    </p>
                </div>
            </div>

            <div class="max-w-md divide-y divide-white/[0.07] border-y border-white/[0.07]">
                @foreach ([
                    ['index' => '01', 'title' => 'Explainable by default', 'text' => 'Every pick includes its reasoning and model version.'],
                    ['index' => '02', 'title' => 'Fourteen markets', 'text' => 'Result, goals, half-time, scorelines, corners and cards.'],
                    ['index' => '03', 'title' => 'No fabricated codes', 'text' => 'A booking code appears only when the bookmaker confirms it.'],
                ] as $item)
                    <div class="flex gap-4 py-3.5">
                        <span class="font-mono text-[9px] text-slate-600">{{ $item['index'] }}</span>
                        <div>
                            <p class="text-[11px] font-medium text-slate-300">{{ $item['title'] }}</p>
                            <p class="mt-0.5 text-[10px] leading-relaxed text-slate-600">{{ $item['text'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="flex items-center gap-3 font-mono text-[9px] uppercase tracking-[0.12em] text-slate-600">
                <span>18+</span>
                <span class="h-3 w-px bg-white/10"></span>
                <p>Analytics, not a bookmaker</p>
            </div>
        </section>

        <section class="flex flex-col">
            <div class="flex items-center justify-between p-5 lg:hidden">
                <x-brand />
                <a href="{{ route('home') }}" class="btn-ghost btn-sm"><i data-lucide="arrow-left" class="h-3.5 w-3.5"></i> Home</a>
            </div>
            <div class="flex flex-1 items-center justify-center px-5 py-10 sm:px-8">
                <div class="w-full max-w-[420px]">
                    <x-flash-toast />
                    @yield('content')
                    <p class="mt-8 text-center font-mono text-[9px] uppercase tracking-[0.1em] text-slate-700">
                        <a href="{{ route('home') }}" class="hover:text-slate-400">Betly</a> · Probabilities, not guarantees
                    </p>
                    <a href="{{ route('privacy') }}" class="mt-3 flex items-center justify-center gap-2 text-[9px] uppercase tracking-[0.1em] text-slate-600 hover:text-slate-400" aria-label="Data protection and privacy — Nigeria Data Protection Commission">
                        <img src="{{ asset('assets/compliance/ndpc.png') }}" alt="Nigeria Data Protection Commission" class="h-6 w-auto" loading="lazy">
                        <span class="font-mono">Data protection</span>
                    </a>
                </div>
            </div>
        </section>
    </main>
    @stack('scripts')
</body>
</html>
