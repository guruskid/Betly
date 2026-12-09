@extends('layouts.auth')

@section('title', 'Verify your email')

@section('content')
    <div class="text-center">
        <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl border border-electric-400/25 bg-electric-400/10 text-electric-300">
            <i data-lucide="mail" class="h-6 w-6"></i>
        </span>
        <h1 class="mt-5 font-display text-[30px] font-bold tracking-tight text-white">Verify your email</h1>
        <p class="mt-3 text-sm leading-relaxed text-slate-400">
            We sent a verification link to <span class="font-medium text-slate-200">{{ auth()->user()->email }}</span>. Open it to unlock saved predictions, your dashboard and betting slip history.
        </p>
    </div>

    <div class="mt-8 space-y-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="btn-primary w-full">Resend verification email</button>
        </form>
        <a href="{{ route('home') }}" class="btn-secondary w-full">Continue exploring as a visitor</a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn-ghost w-full text-xs">Sign out</button>
        </form>
    </div>

    @if (app()->environment('local'))
        <p class="mt-6 text-center text-[11px] text-slate-500">Local mail is written to <span class="font-mono text-slate-400">storage/logs/laravel.log</span>.</p>
    @endif
@endsection
