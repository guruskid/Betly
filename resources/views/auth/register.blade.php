@extends('layouts.auth')

@section('title', 'Create account')

@section('content')
    <div>
        <p class="kicker"><span class="h-px w-6 bg-electric-400/60"></span> Join Betly</p>
        <h1 class="mt-4 font-display text-[30px] font-bold tracking-tight text-white">Start reading the game</h1>
        <p class="mt-2 text-sm text-slate-400">Free to explore. Save picks, build slips and track model accuracy.</p>
    </div>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-5" x-data="{ show: false }">
        @csrf

        @if ($errors->any())
            <div class="rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-sm text-rose-200">
                <div class="flex gap-2">
                    <i data-lucide="circle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
                    <span>{{ $errors->first() }}</span>
                </div>
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="name" class="label">Full name</label>
                <input id="name" name="name" required value="{{ old('name') }}" class="input" placeholder="Alex Morgan" autocomplete="name">
            </div>
            <div>
                <label for="username" class="label">Username <span class="font-normal normal-case tracking-normal text-slate-600">optional</span></label>
                <input id="username" name="username" value="{{ old('username') }}" class="input" placeholder="alexm" autocomplete="username">
            </div>
        </div>

        <div>
            <label for="email" class="label">Email address</label>
            <div class="relative">
                <i data-lucide="mail" class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"></i>
                <input id="email" name="email" type="email" required value="{{ old('email') }}" class="input pl-10" placeholder="you@example.com" autocomplete="email">
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="password" class="label">Password</label>
                <div class="relative">
                    <input id="password" name="password" :type="show ? 'text' : 'password'" required class="input pr-10" placeholder="Min. 8 characters" autocomplete="new-password">
                    <button type="button" @click="show = !show" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-300" aria-label="Toggle password visibility"><i :data-lucide="show ? 'eye-off' : 'eye'" class="h-4 w-4"></i></button>
                </div>
            </div>
            <div>
                <label for="password_confirmation" class="label">Confirm password</label>
                <input id="password_confirmation" name="password_confirmation" :type="show ? 'text' : 'password'" required class="input" placeholder="Repeat password" autocomplete="new-password">
            </div>
        </div>

        <div>
            <label for="timezone" class="label">Timezone</label>
            <select id="timezone" name="timezone" class="select">
                @foreach (['Africa/Lagos' => 'Lagos (WAT)', 'Africa/Accra' => 'Accra (GMT)', 'Africa/Nairobi' => 'Nairobi (EAT)', 'Europe/London' => 'London', 'Europe/Madrid' => 'Madrid', 'America/New_York' => 'New York'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('timezone', 'Africa/Lagos') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <label class="flex items-start gap-2.5 text-xs leading-relaxed text-slate-400">
            <input type="checkbox" name="terms" required class="mt-0.5 h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500 focus:ring-electric-400/40">
            <span>I am 18 or older and agree to the responsible gambling notice. I understand predictions are probabilistic and not guaranteed.</span>
        </label>

        <button type="submit" class="btn-primary w-full">Create account <i data-lucide="arrow-right" class="h-4 w-4"></i></button>
        <p class="text-center text-[11px] text-slate-500">We will send a verification link. You can explore predictions before verifying, but saved items require a verified email.</p>
    </form>

    <p class="mt-6 text-center text-sm text-slate-400">
        Already have an account?
        <a href="{{ route('login') }}" class="font-semibold text-electric-300 hover:text-electric-200">Sign in</a>
    </p>
@endsection
