<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f5f7f4">
    <title>@yield('title', 'Betly — Sport intelligence, not guesswork')</title>
    <meta name="description" content="@yield('description', 'AI-powered football predictions backed by match statistics, historical performance and transparent model probabilities.')">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    @php
        $assetVersion = fn (string $path): string => asset($path).'?v='.(@filemtime(public_path($path)) ?: '1');
    @endphp
    <link rel="preload" as="style" href="{{ $assetVersion('assets/app.css') }}">
    <link rel="stylesheet" href="{{ $assetVersion('assets/app.css') }}">
    <link rel="stylesheet" href="{{ $assetVersion('assets/mobile.css') }}">
    <script type="module" src="{{ $assetVersion('assets/app.js') }}"></script>
    <script type="module" src="{{ $assetVersion('assets/ajax-nav.js') }}"></script>
    <script type="module" src="{{ $assetVersion('assets/builder-add.js') }}"></script>
    @stack('head')
</head>
<body data-layout="app" class="min-h-screen font-sans text-slate-100 antialiased">
    <div id="betly-preloader" class="fixed inset-0 z-[200] flex flex-col items-center justify-center bg-[#f5f7f4] transition-opacity duration-500">
        <div class="flex items-center gap-2.5">
            <x-brand-mark class="h-9 w-auto" />
            <span class="font-display text-[24px] font-bold tracking-[-0.04em] text-[#1c1e19]">Betly</span>
        </div>
        <p class="mt-3 text-[9px] font-bold uppercase tracking-[0.18em] text-[#6f7367]">Sport intelligence</p>
        <div class="mt-5 h-[2px] w-32 overflow-hidden rounded-full bg-[#e2e6e0]">
            <div class="betly-preload-bar h-full w-1/2 rounded-full bg-[#1f7a4d]"></div>
        </div>
    </div>
    @if ($siteAnnouncement ?? null)
        @php
            $announcementTone = match ($siteAnnouncement->level) {
                'success' => 'border-[#b9dbc6] bg-[#edf7f0] text-[#1d7047]',
                'warning' => 'border-[#e8dcc1] bg-[#fbf6e8] text-[#8a6b2a]',
                'error' => 'border-[#e3c6c6] bg-[#fbf4f4] text-[#a13b3b]',
                default => 'border-[#c9dbe7] bg-[#eff6fa] text-[#2f647a]',
            };
        @endphp
        <div
            x-data="{ open: localStorage.getItem('betly.announcement.{{ $siteAnnouncement->id }}') !== '1' }"
            x-show="open"
            x-cloak
            class="fixed inset-0 z-[240] flex items-center justify-center bg-black/55 p-4 backdrop-blur-sm"
            role="dialog"
            aria-modal="true"
            aria-labelledby="site-announcement-title"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-white/10 bg-ink-950 shadow-2xl">
                <div class="border-b px-5 py-4 {{ $announcementTone }}">
                    <p class="font-mono text-[9px] font-bold uppercase tracking-[0.14em]">{{ ucfirst($siteAnnouncement->level) }}</p>
                    <h2 id="site-announcement-title" class="mt-1 font-display text-xl font-bold">{{ $siteAnnouncement->title }}</h2>
                </div>
                <div class="px-5 py-4">
                    <p class="whitespace-pre-line text-sm leading-relaxed text-slate-300">{{ $siteAnnouncement->message }}</p>
                </div>
                <div class="flex flex-wrap justify-end gap-2 border-t border-white/[0.07] px-5 py-4">
                    @if ($siteAnnouncement->action_url && $siteAnnouncement->action_label)
                        <a href="{{ $siteAnnouncement->action_url }}" class="btn-secondary btn-sm" @click="localStorage.setItem('betly.announcement.{{ $siteAnnouncement->id }}', '1')">{{ $siteAnnouncement->action_label }}</a>
                    @endif
                    <button type="button" class="btn-primary btn-sm" @click="open = false; localStorage.setItem('betly.announcement.{{ $siteAnnouncement->id }}', '1')">Got it</button>
                </div>
            </div>
        </div>
    @endif

    <div id="betly-route-progress" class="fixed left-0 top-0 z-[210] h-[2px] w-0 bg-[#1f7a4d] opacity-0"></div>
    <div class="border-b border-white/[0.06]">
        <div class="shell flex items-center justify-between gap-4 py-2 font-mono text-[9px] uppercase tracking-[0.14em] text-slate-500">
            <p class="hidden items-center gap-3 sm:flex">
                <span class="text-slate-300">Independent sport analytics</span>
                <span class="h-3 w-px bg-white/10"></span>
                <span>Probabilities, not guarantees</span>
            </p>
            <p class="ml-auto flex items-center gap-2 whitespace-nowrap sm:gap-3">
                <a href="{{ route('how-it-works') }}" class="hidden hover:text-slate-200 sm:inline">How it works</a>
                <span class="hidden h-3 w-px bg-white/10 sm:block"></span>
                <a href="{{ route('responsible-gambling') }}" class="hover:text-slate-200">18+ Responsible</a>
                <span class="h-3 w-px bg-white/10"></span>
                <span class="flex items-center gap-1.5"><span class="h-1 w-1 rounded-full bg-electric-400"></span>Model online</span>
            </p>
        </div>
    </div>

    @php
        $hasLiveMatches = \App\Models\Fixture::query()
            ->liveNow()
            ->whereHas('recommendedPredictions')
            ->exists();
    @endphp

    <header class="site-header sticky top-0 z-50 border-b border-white/[0.07] bg-ink-950">
        <div class="shell flex h-16 items-center justify-between gap-4">
            <div class="flex items-center gap-8">
                <x-brand />
                <nav class="hidden items-center gap-7 lg:flex" aria-label="Primary">
                    <a href="{{ route('home') }}" class="nav-link {{ request()->routeIs('home') ? 'nav-link-active' : '' }}">Dashboard</a>
                    <a href="{{ route('predictions.index') }}" class="nav-link {{ request()->routeIs('predictions.*') ? 'nav-link-active' : '' }}">Predictions</a>
                    <a href="{{ route('live.index') }}" class="nav-link {{ request()->routeIs('live.*') ? 'nav-link-active' : '' }} inline-flex items-center gap-1.5">
                        Live
                        @if ($hasLiveMatches)
                            <i data-lucide="activity" class="live-nav-icon h-3.5 w-3.5 text-rose-300" data-live-indicator title="Live matches in play" aria-label="Live matches in play"></i>
                        @endif
                    </a>
                    <a href="{{ route('analyzer.index') }}" class="nav-link {{ request()->routeIs('analyzer.*') ? 'nav-link-active' : '' }}">Analyzer</a>
                    <a href="{{ route('results.index') }}" class="nav-link {{ request()->routeIs('results.*') ? 'nav-link-active' : '' }}">Results</a>
                    <a href="{{ route('bookmakers.index') }}" class="nav-link {{ request()->routeIs('bookmakers.*') ? 'nav-link-active' : '' }}">Bookmakers</a>
                    <a href="{{ route('pricing') }}" class="nav-link {{ request()->routeIs('pricing') ? 'nav-link-active' : '' }}">Pricing</a>
                </nav>
            </div>

            <div class="hidden items-center gap-2.5 lg:flex">
                @auth
                    @if (! $accountHasPremium)
                        <a href="{{ route('pricing') }}" class="btn-primary btn-sm">Upgrade</a>
                    @else
                        <span class="rounded-full bg-[#eef3eb] px-2.5 py-1 text-[8px] font-bold uppercase tracking-[0.08em] text-[#1d7047]">Pro</span>
                    @endif
                    <a href="{{ route('notifications.index') }}" class="relative icon-btn h-9 w-9" title="Notifications" aria-label="Notifications">
                        <i data-lucide="bell" class="h-4 w-4"></i>
                        @if ($accountUnreadNotifications > 0)
                            <span class="absolute -right-1.5 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-electric-400 px-1 text-[8px] font-bold text-ink-950">{{ min(99, $accountUnreadNotifications) }}</span>
                        @endif
                    </a>
                    <a href="{{ route('watchlist.index') }}" class="icon-btn h-9 w-9" title="Watchlist" aria-label="Watchlist">
                        <i data-lucide="eye" class="h-4 w-4"></i>
                    </a>
                    <a href="{{ route('saved-filters.index') }}" class="icon-btn h-9 w-9" title="Saved filters" aria-label="Saved filters">
                        <i data-lucide="list-filter" class="h-4 w-4"></i>
                    </a>
                    <a href="{{ route('builder.index') }}" class="relative icon-btn h-9 w-9" data-builder-link title="Prediction builder" aria-label="Prediction builder">
                        <i data-lucide="layers" class="h-4 w-4"></i>
                        @if (count((array) session('builder.selections', [])) > 0)
                            <span class="absolute -right-1.5 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-electric-400 px-1 text-[9px] font-bold text-ink-950" data-builder-count>{{ count((array) session('builder.selections', [])) }}</span>
                        @endif
                    </a>
                    <div x-data="{ open: false }" class="relative">
                        <button @click="open = !open" @click.outside="open = false" class="flex items-center gap-2 rounded-xl border border-white/10 bg-white/[0.04] py-1 pl-1 pr-2.5 transition hover:border-white/20" aria-label="Account menu">
                            <span class="grid h-7 w-7 place-items-center rounded-lg bg-gradient-to-br from-electric-400/25 to-electric-600/15 text-[10px] font-bold text-electric-200">{{ auth()->user()->initials() }}</span>
                            <span class="max-w-24 truncate text-xs font-medium text-slate-200">{{ auth()->user()->name }}</span>
                            <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-slate-500"></i>
                        </button>
                        <div x-show="open" x-cloak x-transition.origin.top.right class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-white/10 bg-ink-850 shadow-2xl">
                            <div class="border-b border-white/[0.07] px-4 py-3">
                                <p class="truncate text-sm font-semibold text-white">{{ auth()->user()->name }}</p>
                                <p class="truncate text-[11px] text-slate-500">{{ auth()->user()->email }}</p>
                            </div>
                            <div class="p-1.5">
                                <a href="{{ route('dashboard') }}" class="admin-link"><i data-lucide="layout-dashboard" class="h-4 w-4"></i> My dashboard</a>
                                <a href="{{ route('notifications.index') }}" class="admin-link"><i data-lucide="bell" class="h-4 w-4"></i> Notifications</a>
                                <a href="{{ route('watchlist.index') }}" class="admin-link"><i data-lucide="eye" class="h-4 w-4"></i> Watchlist</a>
                                <a href="{{ route('saved-filters.index') }}" class="admin-link"><i data-lucide="list-filter" class="h-4 w-4"></i> Saved filters</a>
                                <a href="{{ route('dashboard.saved') }}" class="admin-link"><i data-lucide="bookmark" class="h-4 w-4"></i> Saved predictions</a>
                                <a href="{{ route('dashboard.slips') }}" class="admin-link"><i data-lucide="file-text" class="h-4 w-4"></i> My betting slips</a>
                                <a href="{{ route('pricing') }}" class="admin-link"><i data-lucide="credit-card" class="h-4 w-4"></i> Plan & billing</a>
                                <a href="{{ route('profile.edit') }}" class="admin-link"><i data-lucide="settings" class="h-4 w-4"></i> Profile settings</a>
                                @if (auth()->user()->isAdmin())
                                    <a href="{{ route('admin.dashboard') }}" class="admin-link text-electric-300"><i data-lucide="shield" class="h-4 w-4"></i> Admin console</a>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('logout') }}" class="border-t border-white/[0.07] p-1.5">
                                @csrf
                                <button type="submit" class="admin-link w-full text-rose-300 hover:bg-rose-500/10"><i data-lucide="log-out" class="h-4 w-4"></i> Sign out</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('builder.index') }}" class="relative icon-btn h-9 w-9" data-builder-link title="Prediction builder" aria-label="Prediction builder">
                        <i data-lucide="layers" class="h-4 w-4"></i>
                        @if (count((array) session('builder.selections', [])) > 0)
                            <span class="absolute -right-1.5 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-electric-400 px-1 text-[9px] font-bold text-ink-950" data-builder-count>{{ count((array) session('builder.selections', [])) }}</span>
                        @endif
                    </a>
                    <a href="{{ route('login') }}" class="btn-ghost btn-sm">Sign in</a>
                    <a href="{{ route('register') }}" class="btn-primary btn-sm">Get started</a>
                @endauth
            </div>

            <div class="flex items-center gap-2 lg:hidden">
                <a href="{{ route('builder.index') }}" class="relative icon-btn h-9 w-9" data-builder-link aria-label="Prediction builder">
                    <i data-lucide="layers" class="h-4 w-4"></i>
                    @if (count((array) session('builder.selections', [])) > 0)
                        <span class="absolute -right-1.5 -top-1.5 grid h-4 min-w-4 place-items-center rounded-full bg-electric-400 px-1 text-[9px] font-bold text-ink-950" data-builder-count>{{ count((array) session('builder.selections', [])) }}</span>
                    @endif
                </a>
                <button type="button" x-data @click="$dispatch('toggle-mobile-nav')" class="icon-btn h-9 w-9" aria-label="Open navigation">
                    <i data-lucide="menu" class="h-5 w-5"></i>
                </button>
            </div>
        </div>

        <div
            x-data="{ open: false }"
            @toggle-mobile-nav.window="open = !open"
            @keydown.escape.window="open = false"
            x-show="open"
            x-cloak
            x-transition.opacity.duration.150ms
            class="mobile-menu-overlay fixed inset-0 bg-black/60 backdrop-blur-sm lg:hidden"
            aria-label="Mobile navigation overlay"
        >
            <button type="button" @click="open = false" class="absolute inset-0 h-full w-full cursor-default" aria-label="Close navigation"></button>
            <div x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-4 opacity-0" x-transition:enter-end="translate-y-0 opacity-100" class="mobile-site-nav absolute left-3 right-3 top-20 rounded-2xl border border-white/10 bg-ink-950 shadow-2xl">
                <div class="flex items-center justify-between border-b border-white/[0.07] px-4 py-3">
                    <p class="text-xs font-semibold text-white">Menu</p>
                    <button type="button" @click="open = false" class="icon-btn h-10 w-10" aria-label="Close menu"><i data-lucide="x" class="h-5 w-5"></i></button>
                </div>
                <div class="space-y-3 p-4">
                    <nav class="grid gap-1">
                    <a href="{{ route('home') }}" class="admin-link {{ request()->routeIs('home') ? 'admin-link-active' : '' }}"><i data-lucide="home" class="h-4 w-4"></i> Dashboard</a>
                    <a href="{{ route('predictions.index') }}" class="admin-link {{ request()->routeIs('predictions.*') ? 'admin-link-active' : '' }}"><i data-lucide="sparkles" class="h-4 w-4"></i> Predictions</a>
                    <a href="{{ route('live.index') }}" class="admin-link {{ request()->routeIs('live.*') ? 'admin-link-active' : '' }}"><i data-lucide="activity" class="h-4 w-4 {{ $hasLiveMatches ? 'live-nav-icon text-rose-300' : '' }}" @if ($hasLiveMatches) data-live-indicator title="Live matches in play" aria-label="Live matches in play" @endif></i> Live</a>
                    <a href="{{ route('analyzer.index') }}" class="admin-link {{ request()->routeIs('analyzer.*') ? 'admin-link-active' : '' }}"><i data-lucide="scan-search" class="h-4 w-4"></i> Analyzer</a>
                    <a href="{{ route('results.index') }}" class="admin-link {{ request()->routeIs('results.*') ? 'admin-link-active' : '' }}"><i data-lucide="bar-chart-3" class="h-4 w-4"></i> Results</a>
                    <a href="{{ route('bookmakers.index') }}" class="admin-link {{ request()->routeIs('bookmakers.*') ? 'admin-link-active' : '' }}"><i data-lucide="wallet" class="h-4 w-4"></i> Bookmakers</a>
                    <a href="{{ route('pricing') }}" class="admin-link {{ request()->routeIs('pricing') ? 'admin-link-active' : '' }}"><i data-lucide="credit-card" class="h-4 w-4"></i> Pricing</a>
                    @auth
                        <a href="{{ route('dashboard') }}" class="admin-link {{ request()->routeIs('dashboard') ? 'admin-link-active' : '' }}"><i data-lucide="layout-dashboard" class="h-4 w-4"></i> My dashboard</a>
                        <a href="{{ route('notifications.index') }}" class="admin-link {{ request()->routeIs('notifications.*') ? 'admin-link-active' : '' }}"><i data-lucide="bell" class="h-4 w-4"></i> Notifications</a>
                        <a href="{{ route('watchlist.index') }}" class="admin-link {{ request()->routeIs('watchlist.*') ? 'admin-link-active' : '' }}"><i data-lucide="eye" class="h-4 w-4"></i> Watchlist</a>
                        <a href="{{ route('saved-filters.index') }}" class="admin-link {{ request()->routeIs('saved-filters.*') ? 'admin-link-active' : '' }}"><i data-lucide="list-filter" class="h-4 w-4"></i> Saved filters</a>
                    @endauth
                    </nav>
                    <div class="grid grid-cols-2 gap-2 border-t border-white/[0.07] pt-3">
                        @auth
                            <a href="{{ route('dashboard') }}" class="btn-secondary btn-sm">Dashboard</a>
                            <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-danger btn-sm w-full">Sign out</button></form>
                        @else
                            <a href="{{ route('login') }}" class="btn-secondary btn-sm">Sign in</a>
                            <a href="{{ route('register') }}" class="btn-primary btn-sm">Get started</a>
                        @endauth
                    </div>
                </div>
            </div>
        </div>
    </header>

    <x-flash-toast />

    @auth
        @if ($accountRemindersEnabled && auth()->user()->play_reminder_minutes > 0)
            <div
                x-data="{ show: false }"
                x-init="window.setTimeout(() => show = true, {{ auth()->user()->play_reminder_minutes * 60000 }})"
                x-show="show"
                x-cloak
                class="fixed inset-x-4 bottom-4 z-40 mx-auto max-w-xl rounded-xl border border-amber-400/25 bg-[#f6efdf] p-4 shadow-2xl"
                role="status"
            >
                <div class="flex items-start gap-3">
                    <i data-lucide="clock-3" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300"></i>
                    <p class="min-w-0 flex-1 text-xs leading-relaxed text-amber-900">Take a moment to review your time and decisions. Betly predictions are not guarantees, and you should never chase a loss.</p>
                    <button type="button" @click="show = false" class="shrink-0 text-amber-300" aria-label="Dismiss reminder"><i data-lucide="x" class="h-4 w-4"></i></button>
                </div>
            </div>
        @endif
    @endauth

    <main class="min-h-[70vh]">
        @yield('content')
    </main>

    @if (! View::hasSection('hide-footer'))
    <footer class="mt-12 border-t border-[#e2e6e0] bg-[#fafcf9]">
        <div class="shell py-12">
            <div class="footer-grid grid gap-8 md:grid-cols-2 lg:grid-cols-[1.5fr_0.8fr_0.8fr_1.2fr]">
                <div>
                    <x-brand />
                    <p class="mt-4 max-w-xs text-[13px] leading-relaxed text-slate-500">
                        Sport intelligence built on transparent statistical models. We show the probability, the reasoning and the historical record — never a guaranteed win.
                    </p>
                    <div class="mt-4">
                        @if (\App\Models\SystemSetting::get('football.data_mode', config('football.active_key') ? 'live' : 'demo') === 'demo')
                            <span class="badge text-amber-300/90">Demo dataset</span>
                        @else
                            <span class="badge text-sky-300/90">Live provider</span>
                        @endif
                    </div>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-500">Product</p>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-400">
                        <li><a href="{{ route('predictions.index') }}" class="hover:text-white">Predictions</a></li>
                        <li><a href="{{ route('live.index') }}" class="hover:text-white">Live scores</a></li>
                        <li><a href="{{ route('analyzer.index') }}" class="hover:text-white">Bet-code analyzer</a></li>
                        <li><a href="{{ route('builder.index') }}" class="hover:text-white">Prediction builder</a></li>
                        <li><a href="{{ route('results.index') }}" class="hover:text-white">Results & transparency</a></li>
                    </ul>
                </div>
                <div>
                    <p class="text-[11px] font-semibold uppercase tracking-[0.18em] text-slate-500">Resources</p>
                    <ul class="mt-4 space-y-2.5 text-sm text-slate-400">
                        <li><a href="{{ route('how-it-works') }}" class="hover:text-white">How our AI works</a></li>
                        <li><a href="{{ route('bookmakers.index') }}" class="hover:text-white">Bookmaker codes</a></li>
                        <li><a href="{{ route('pricing') }}" class="hover:text-white">Plans & pricing</a></li>
                        <li><a href="{{ route('responsible-gambling') }}" class="hover:text-white">Responsible gambling</a></li>
                        <li><a href="{{ route('privacy') }}" class="hover:text-white">Privacy & data protection</a></li>
                        <li><a href="{{ route('terms') }}" class="hover:text-white">Terms of Service</a></li>
                        <li><a href="{{ route('support') }}" class="hover:text-white">Support & contact</a></li>
                        <li><a href="{{ route('home') }}#platform-stats" class="hover:text-white">Model performance</a></li>
                    </ul>
                </div>
                <div class="border-l border-rose-400/25 pl-4">
                    <div class="flex items-center gap-2">
                        <span class="font-mono text-[9px] uppercase tracking-[0.14em] text-rose-300">18+</span>
                        <p class="font-mono text-[9px] uppercase tracking-[0.14em] text-rose-300">Responsible gambling</p>
                    </div>
                    <p class="mt-3 text-[11px] leading-relaxed text-slate-500">
                        Betly is an analytics service, not a bookmaker. Probabilities are estimates, not guarantees. Never stake money you cannot afford to lose.
                    </p>
                    <a href="{{ route('responsible-gambling') }}" class="mt-2 inline-flex items-center gap-1 font-mono text-[9px] uppercase tracking-[0.12em] text-rose-300 hover:text-rose-200">Support resources <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <img src="{{ asset('assets/badges/google-play.png') }}" alt="Get it on Google Play — coming soon" title="Coming soon" class="h-8 w-auto opacity-90">
                        <img src="{{ asset('assets/badges/app-store.svg') }}" alt="Download on the App Store — coming soon" title="Coming soon" class="h-8 w-auto opacity-90">
                    </div>
                    <p class="mt-2 font-mono text-[8px] uppercase tracking-[0.12em] text-slate-600">Mobile app — coming soon</p>
                </div>
            </div>
            <div class="mt-10 flex flex-col gap-3 border-t border-white/[0.07] pt-6 text-[11px] text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <p>© {{ now()->year }} Betly. All rights reserved.</p>
                    <a href="{{ route('privacy') }}" class="inline-flex items-center gap-2 hover:text-slate-300" aria-label="Data protection and privacy — Nigeria Data Protection Commission">
                        <img src="{{ asset('assets/compliance/ndpc.png') }}" alt="Nigeria Data Protection Commission" class="h-7 w-auto" loading="lazy">
                        <span class="font-mono text-[9px] uppercase tracking-[0.12em]">Data protection</span>
                    </a>
                </div>
                <p class="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <span>Predictions are probabilistic, not guaranteed.</span>
                    <a href="{{ route('terms') }}" class="hover:text-slate-300">Terms</a>
                    <a href="{{ route('responsible-gambling') }}" class="hover:text-slate-300">Safer play</a>
                </p>
            </div>
        </div>
    </footer>
    @endif

    @if ($celebrationSlip ?? null)
        @include('components.slip-celebration', ['slip' => $celebrationSlip])
    @endif

    @stack('scripts')
</body>
</html>
