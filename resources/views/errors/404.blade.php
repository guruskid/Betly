@extends('layouts.app')

@section('title', 'Page not found — Betly')

@section('content')
    <div class="shell flex min-h-[60vh] flex-col items-center justify-center py-20 text-center">
        <p class="font-display text-6xl font-bold text-gradient-green">404</p>
        <h1 class="mt-4 font-display text-[25px] font-bold text-white">That page has gone off target.</h1>
        <p class="mt-2 max-w-md text-sm leading-relaxed text-slate-400">The link may be outdated, or the fixture or prediction may have been removed. Try the prediction feed instead.</p>
        <div class="mt-6 flex flex-wrap justify-center gap-2">
            <a href="{{ route('home') }}" class="btn-primary btn-sm">Back to home</a>
            <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm">Explore predictions</a>
        </div>
    </div>
@endsection
