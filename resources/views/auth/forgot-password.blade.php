@extends('layouts.auth')

@section('title', 'Reset password')

@section('content')
    <div>
        <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Account recovery</p>
        <h1 class="mt-4 font-display text-[30px] font-bold tracking-tight text-white">Forgot your password?</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-400">Enter your email and we will send a secure reset link. The link expires after 60 minutes.</p>
    </div>

    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-5">
        @csrf
        @if ($errors->any())
            <div class="rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-sm text-rose-200">{{ $errors->first() }}</div>
        @endif
        <div>
            <label for="email" class="label">Email address</label>
            <div class="relative">
                <i data-lucide="mail" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"></i>
                <input id="email" name="email" type="email" required value="{{ old('email') }}" class="input pl-10" placeholder="you@example.com">
            </div>
        </div>
        <button type="submit" class="btn-primary w-full">Send reset link <i data-lucide="arrow-right" class="h-4 w-4"></i></button>
    </form>

    <p class="mt-6 text-center text-sm text-slate-400">
        Remembered it?
        <a href="{{ route('login') }}" class="font-semibold text-electric-300 hover:text-electric-200">Back to sign in</a>
    </p>
@endsection
