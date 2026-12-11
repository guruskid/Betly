@extends('layouts.app')

@section('title', 'Page expired — Betly')

@section('content')
    <div class="shell flex min-h-[60vh] flex-col items-center justify-center py-20 text-center">
        <span class="grid h-16 w-16 place-items-center rounded-2xl border border-amber-400/25 bg-amber-500/10 text-amber-300"><i data-lucide="timer-off" class="h-7 w-7"></i></span>
        <p class="mt-5 font-mono text-[10px] uppercase tracking-[0.14em] text-slate-500">419 · Security token expired</p>
        <h1 class="mt-2 font-display text-[25px] font-bold text-white">That page expired.</h1>
        <p class="mt-2 max-w-md text-sm leading-relaxed text-slate-400">Your security token is no longer valid. Refresh the page and try again. If you were signing in, enter your details once more.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="{{ route('home') }}" class="btn-primary btn-sm">Back home</a>
            <a href="{{ route('login') }}" class="btn-secondary btn-sm">Sign in again</a>
        </div>
    </div>
@endsection
