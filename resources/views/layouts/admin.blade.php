<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#f5f7f4">
    <title>@yield('title', 'Admin') · Betly</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preload" as="style" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/app.css') }}">
    <link rel="stylesheet" href="{{ asset('assets/mobile.css') }}">
    @php
        $assetVersion = fn (string $path): string => asset($path).'?v='.(@filemtime(public_path($path)) ?: '1');
    @endphp
    <script type="module" src="{{ $assetVersion('assets/app.js') }}"></script>
    <script type="module" src="{{ $assetVersion('assets/ajax-nav.js') }}"></script>
    @stack('head')
</head>
<body data-layout="admin" class="min-h-screen bg-ink-950 text-slate-100">
    <div x-data="{ sidebarOpen: false }" class="min-h-screen">
        <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false" class="fixed inset-0 z-40 bg-black/70 backdrop-blur-sm lg:hidden"></div>

        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-white/[0.07] bg-ink-900/95 transition-transform duration-300 lg:translate-x-0"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex h-16 items-center justify-between border-b border-white/[0.07] px-4">
                <x-brand />
                <button @click="sidebarOpen = false" class="icon-btn h-8 w-8 lg:hidden" aria-label="Close sidebar"><i data-lucide="x" class="h-4 w-4"></i></button>
            </div>

            <div class="flex-1 space-y-6 overflow-y-auto px-3 py-5">
                <div>
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-600">Overview</p>
                    <a href="{{ route('admin.dashboard') }}" class="admin-link {{ request()->routeIs('admin.dashboard') ? 'admin-link-active' : '' }}"><i data-lucide="layout-dashboard" class="h-4 w-4"></i> Control centre</a>
                    <a href="{{ route('admin.accuracy') }}" class="admin-link {{ request()->routeIs('admin.accuracy') ? 'admin-link-active' : '' }}"><i data-lucide="gauge" class="h-4 w-4"></i> Model accuracy</a>
                </div>
                <div>
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-600">Football data</p>
                    <a href="{{ route('admin.fixtures.index') }}" class="admin-link {{ request()->routeIs('admin.fixtures.*') ? 'admin-link-active' : '' }}"><i data-lucide="calendar-days" class="h-4 w-4"></i> Fixtures</a>
                    <a href="{{ route('admin.leagues.index') }}" class="admin-link {{ request()->routeIs('admin.leagues.*') ? 'admin-link-active' : '' }}"><i data-lucide="trophy" class="h-4 w-4"></i> Leagues</a>
                    <a href="{{ route('admin.teams.index') }}" class="admin-link {{ request()->routeIs('admin.teams.*') ? 'admin-link-active' : '' }}"><i data-lucide="shield" class="h-4 w-4"></i> Teams</a>
                    <a href="{{ route('admin.markets.index') }}" class="admin-link {{ request()->routeIs('admin.markets.*') ? 'admin-link-active' : '' }}"><i data-lucide="layers" class="h-4 w-4"></i> Markets</a>
                </div>
                <div>
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-600">Intelligence</p>
                    <a href="{{ route('admin.predictions.index') }}" class="admin-link {{ request()->routeIs('admin.predictions.*') ? 'admin-link-active' : '' }}"><i data-lucide="sparkles" class="h-4 w-4"></i> AI predictions</a>
                    <a href="{{ route('admin.results.index') }}" class="admin-link {{ request()->routeIs('admin.results.*') ? 'admin-link-active' : '' }}"><i data-lucide="circle-check" class="h-4 w-4"></i> Results & settlement</a>
                    <a href="{{ route('admin.ai.index') }}" class="admin-link {{ request()->routeIs('admin.ai.*') ? 'admin-link-active' : '' }}"><i data-lucide="brain" class="h-4 w-4"></i> AI engine</a>
                    <a href="{{ route('admin.intelligence.index') }}" class="admin-link {{ request()->routeIs('admin.intelligence.*') ? 'admin-link-active' : '' }}"><i data-lucide="network" class="h-4 w-4"></i> Model intelligence</a>
                </div>
                <div>
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-600">Operations</p>
                    <a href="{{ route('admin.health') }}" class="admin-link {{ request()->routeIs('admin.health') ? 'admin-link-active' : '' }}"><i data-lucide="activity" class="h-4 w-4"></i> Operational health</a>
                    <a href="{{ route('admin.integrations.football') }}" class="admin-link {{ request()->routeIs('admin.integrations.football*') ? 'admin-link-active' : '' }}"><i data-lucide="database" class="h-4 w-4"></i> Football API</a>
                    <a href="{{ route('admin.integrations.bookmakers') }}" class="admin-link {{ request()->routeIs('admin.integrations.bookmakers*') ? 'admin-link-active' : '' }}"><i data-lucide="wallet" class="h-4 w-4"></i> Bookmakers</a>
                    <a href="{{ route('admin.logs.index') }}" class="admin-link {{ request()->routeIs('admin.logs.*') ? 'admin-link-active' : '' }}"><i data-lucide="scroll-text" class="h-4 w-4"></i> System logs</a>
                    <a href="{{ route('admin.audit-logs.index') }}" class="admin-link {{ request()->routeIs('admin.audit-logs.*') ? 'admin-link-active' : '' }}"><i data-lucide="shield-check" class="h-4 w-4"></i> Audit trail</a>
                </div>
                <div>
                    <p class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-600">Platform</p>
                    <a href="{{ route('admin.users.index') }}" class="admin-link {{ request()->routeIs('admin.users.*') ? 'admin-link-active' : '' }}"><i data-lucide="users" class="h-4 w-4"></i> Users</a>
                    <a href="{{ route('admin.announcements.index') }}" class="admin-link {{ request()->routeIs('admin.announcements.*') ? 'admin-link-active' : '' }}"><i data-lucide="megaphone" class="h-4 w-4"></i> Announcements</a>
                    <a href="{{ route('admin.plans.index') }}" class="admin-link {{ request()->routeIs('admin.plans.*', 'admin.subscriptions.*') ? 'admin-link-active' : '' }}"><i data-lucide="credit-card" class="h-4 w-4"></i> Plans & billing</a>
                    <a href="{{ route('admin.revenue') }}" class="admin-link {{ request()->routeIs('admin.revenue') ? 'admin-link-active' : '' }}"><i data-lucide="banknote" class="h-4 w-4"></i> Revenue</a>
                    <a href="{{ route('admin.settings.index') }}" class="admin-link {{ request()->routeIs('admin.settings.*') ? 'admin-link-active' : '' }}"><i data-lucide="settings" class="h-4 w-4"></i> Settings</a>
                </div>
            </div>

            <div class="border-t border-white/[0.07] p-3">
                <div class="flex items-center gap-2 rounded-xl bg-white/[0.03] p-2.5">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-gradient-to-br from-electric-400/25 to-electric-600/15 text-[10px] font-bold text-electric-200">{{ auth()->user()->initials() }}</span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-xs font-semibold text-white">{{ auth()->user()->name }}</p>
                        <p class="truncate text-[10px] text-slate-500">{{ auth()->user()->role?->name ?? 'Administrator' }}</p>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="text-slate-500 hover:text-rose-300" title="Sign out"><i data-lucide="log-out" class="h-4 w-4"></i></button></form>
                </div>
            </div>
        </aside>

        <div class="lg:pl-64">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-white/[0.07] bg-ink-950/85 px-4 backdrop-blur-xl sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button @click="sidebarOpen = true" class="icon-btn h-9 w-9 lg:hidden" aria-label="Open sidebar"><i data-lucide="menu" class="h-5 w-5"></i></button>
                    <div class="min-w-0">
                        <p class="text-[10px] font-semibold uppercase tracking-[0.18em] text-slate-500">Admin console</p>
                        <h1 class="truncate font-display text-base font-semibold text-white">@yield('title', 'Control centre')</h1>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('home') }}" class="btn-ghost btn-sm hidden sm:inline-flex"><i data-lucide="external-link" class="h-3.5 w-3.5"></i> View site</a>
                    <a href="{{ route('admin.ai.index') }}" class="icon-btn h-9 w-9" title="AI engine status"><i data-lucide="cpu" class="h-4 w-4"></i></a>
                    <a href="{{ route('admin.settings.index') }}" class="icon-btn h-9 w-9" title="Settings"><i data-lucide="settings" class="h-4 w-4"></i></a>
                </div>
            </header>

            <main class="admin-mobile-content px-4 py-6 sm:px-6 lg:py-8">
                <x-flash-toast />
                @yield('content')
            </main>
        </div>
    </div>
    @stack('scripts')
</body>
</html>
