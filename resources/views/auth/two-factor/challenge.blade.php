@extends('layouts.auth')

@section('title', 'Security verification')

@section('content')
    <div class="mb-7">
        <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-electric-300">Two-factor authentication</p>
        <h2 class="mt-2 font-display text-[29px] font-bold tracking-tight text-white">Verify your sign-in</h2>
        <p class="mt-2 text-xs leading-relaxed text-slate-500">Enter the six-digit code from your authenticator app, or use a recovery code.</p>
    </div>

    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="space-y-4">
        @csrf
        <div>
            <label for="code" class="label">Authentication or recovery code</label>
            <input id="code" name="code" value="{{ old('code') }}" required autofocus autocomplete="one-time-code" class="input text-center font-mono tracking-[0.3em]" placeholder="000000">
            @error('code') <p class="mt-1.5 text-[11px] text-rose-300">{{ $message }}</p> @enderror
        </div>
        <button type="submit" class="btn-primary w-full justify-center">Verify and sign in</button>
    </form>

    <p class="mt-5 text-center text-[11px] text-slate-500">
        <a href="{{ route('login') }}" class="font-semibold text-slate-300 hover:text-white">Return to sign in</a>
    </p>
@endsection
