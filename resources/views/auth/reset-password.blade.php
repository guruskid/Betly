@extends('layouts.auth')

@section('title', 'Choose a new password')

@section('content')
    <div>
        <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Account recovery</p>
        <h1 class="mt-4 font-display text-[30px] font-bold tracking-tight text-white">Choose a new password</h1>
        <p class="mt-2 text-sm text-slate-400">Use at least 8 characters with letters and numbers.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="mt-8 space-y-5" x-data="{ show: false }">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        @if ($errors->any())
            <div class="rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-sm text-rose-200">{{ $errors->first() }}</div>
        @endif

        <div>
            <label for="email" class="label">Email address</label>
            <input id="email" name="email" type="email" required value="{{ old('email', $request->email) }}" class="input">
        </div>
        <div>
            <label for="password" class="label">New password</label>
            <div class="relative">
                <input id="password" name="password" :type="show ? 'text' : 'password'" required class="input pr-10" autocomplete="new-password">
                <button type="button" @click="show = !show" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-300" aria-label="Toggle password visibility"><i :data-lucide="show ? 'eye-off' : 'eye'" class="h-4 w-4"></i></button>
            </div>
        </div>
        <div>
            <label for="password_confirmation" class="label">Confirm new password</label>
            <input id="password_confirmation" name="password_confirmation" :type="show ? 'text' : 'password'" required class="input" autocomplete="new-password">
        </div>
        <button type="submit" class="btn-primary w-full">Reset password <i data-lucide="arrow-right" class="h-4 w-4"></i></button>
    </form>
@endsection
