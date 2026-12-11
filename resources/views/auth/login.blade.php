@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <div>
        <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Welcome back</p>
        <h1 class="mt-4 font-display text-[30px] font-bold tracking-tight text-white">Sign in to Betly</h1>
        <p class="mt-2 text-sm text-slate-400">Track saved predictions, build slips and monitor your record.</p>
    </div>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-5" x-data="{ show: false }">
        @csrf

        @if (session('error'))
            <div class="rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-sm text-rose-200">
                <div class="flex gap-2">
                    <i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <span>{{ session('error') }}</span>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-sm text-rose-200">
                <div class="flex gap-2">
                    <i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            </div>
        @endif

        <div>
            <label for="email" class="label">Email address</label>
            <div class="relative">
                <i data-lucide="mail" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"></i>
                <input id="email" name="email" type="email" autocomplete="email" required value="{{ old('email') }}" class="input pl-10" placeholder="you@example.com">
            </div>
        </div>

        <div>
            <div class="flex items-center justify-between">
                <label for="password" class="label">Password</label>
                <a href="{{ route('password.request') }}" class="text-[11px] font-medium text-electric-300 hover:text-electric-200">Forgot password?</a>
            </div>
            <div class="relative">
                <i data-lucide="lock" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"></i>
                <input id="password" name="password" :type="show ? 'text' : 'password'" autocomplete="current-password" required class="input px-10" placeholder="••••••••">
                <button type="button" @click="show = !show" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-300" :aria-label="show ? 'Hide password' : 'Show password'">
                    <i :data-lucide="show ? 'eye-off' : 'eye'" class="h-4 w-4"></i>
                </button>
            </div>
        </div>

        <div class="flex items-start gap-2.5 rounded-xl border border-white/[0.07] bg-white/[0.025] p-3 text-[10px] leading-relaxed text-slate-500">
            <i data-lucide="shield-check" class="mt-0.5 h-3.5 w-3.5 shrink-0 text-electric-300"></i>
            <p><span class="font-semibold text-slate-300">One device at a time.</span> Signing in here signs out your other browser sessions and the mobile app.</p>
        </div>

        <button type="submit" class="btn-primary w-full">Sign in <i data-lucide="arrow-right" class="h-4 w-4"></i></button>

        @if (app()->environment('local'))
            <div class="rounded-xl border border-white/[0.07] bg-white/[0.025] p-3 text-[11px] text-slate-400">
                <p class="font-semibold text-slate-300">Local demo accounts</p>
                <p class="mt-1">Member: <span class="font-mono text-electric-300">demo@betly.test</span> / <span class="font-mono">Demo@12345</span></p>
                <p>Admin: <span class="font-mono text-electric-300">admin@betly.test</span> / <span class="font-mono">Admin@12345</span></p>
            </div>
        @endif
    </form>

    <p class="mt-6 text-center text-sm text-slate-400">
        New to Betly?
        <a href="{{ route('register') }}" class="font-semibold text-electric-300 hover:text-electric-200">Create an account</a>
    </p>
@endsection
