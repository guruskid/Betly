@extends('layouts.app')

@section('title', 'Access denied — Betly')

@section('content')
    <div class="shell flex min-h-[60vh] flex-col items-center justify-center py-20 text-center">
        <span class="grid h-16 w-16 place-items-center rounded-2xl border border-rose-400/25 bg-rose-500/10 text-rose-300"><i data-lucide="lock" class="h-7 w-7"></i></span>
        <h1 class="mt-5 font-display text-[25px] font-bold text-white">This area needs different access.</h1>
        <p class="mt-2 max-w-md text-sm leading-relaxed text-slate-400">You do not have permission to view this page. If you believe this is a mistake, sign in with the correct account.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="{{ route('dashboard') }}" class="btn-primary btn-sm">My dashboard</a>
            <a href="{{ route('home') }}" class="btn-secondary btn-sm">Back home</a>
        </div>
    </div>
@endsection
