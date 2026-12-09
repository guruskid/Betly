@extends('layouts.dashboard')

@section('title', 'Set up two-factor authentication')

@section('dashboard')
    <section class="mx-auto max-w-2xl space-y-6">
        <div class="surface p-5 sm:p-6">
            <p class="text-[10px] font-semibold uppercase tracking-[0.16em] text-electric-300">Account security</p>
            <h2 class="mt-2 font-display text-xl font-bold text-white">Connect an authenticator app</h2>
            <p class="mt-2 text-xs leading-relaxed text-slate-500">Add the account in your authenticator, then confirm setup with your password and the current six-digit code.</p>

            <div class="mt-5 rounded-xl border border-white/[0.08] bg-ink-950/60 p-4">
                <p class="text-[10px] uppercase tracking-wider text-slate-500">Setup key</p>
                <code class="mt-2 block break-all font-mono text-sm text-electric-200">{{ $secret }}</code>
            </div>

            <div class="mt-4">
                <p class="text-[10px] uppercase tracking-wider text-slate-500">Authenticator URI</p>
                <a href="{{ $otpauthUri }}" class="mt-2 block break-all text-[11px] text-slate-400 hover:text-electric-300">{{ $otpauthUri }}</a>
            </div>
        </div>

        <form method="POST" action="{{ route('two-factor.enable') }}" class="surface p-5 sm:p-6">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="current_password" class="label">Current password</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="input">
                </div>
                <div>
                    <label for="code" class="label">Six-digit code</label>
                    <input id="code" name="code" inputmode="numeric" maxlength="6" pattern="\d{6}" required autocomplete="one-time-code" class="input font-mono">
                </div>
            </div>
            @if ($errors->any())
                <p class="mt-3 text-xs text-rose-300">{{ $errors->first() }}</p>
            @endif
            <div class="mt-5 flex justify-end">
                <button type="submit" class="btn-primary btn-sm">Enable two-factor authentication</button>
            </div>
        </form>
    </section>
@endsection
