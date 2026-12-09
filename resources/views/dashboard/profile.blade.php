@extends('layouts.dashboard')

@section('title', 'Profile settings')

@section('dashboard')
    @if (! auth()->user()->hasVerifiedEmail())
        <div class="mb-5 flex flex-col gap-3 rounded-xl border border-amber-400/25 bg-amber-400/[0.06] p-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-2.5">
                <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0 text-amber-300"></i>
                <div>
                    <p class="text-xs font-semibold text-amber-200">Your email is not verified</p>
                    <p class="mt-0.5 text-[11px] text-amber-100/70">Verify to use your dashboard, saved predictions and betting slips.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('verification.send') }}">@csrf<button class="btn-secondary btn-sm">Resend link</button></form>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[1fr_0.7fr]">
        <div class="space-y-6">
            <form method="POST" action="{{ route('profile.update') }}" class="surface p-5 sm:p-6">
                @csrf
                @method('PATCH')
                <div>
                    <h2 class="font-display text-[18px] font-bold text-white">Profile details</h2>
                    <p class="mt-1 text-[11px] text-slate-500">Changing your email will require verification again.</p>
                </div>

                @if ($errors->any())
                    <div class="mt-4 rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-xs text-rose-200">{{ $errors->first() }}</div>
                @endif

                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="name">Full name</label>
                        <input id="name" name="name" value="{{ old('name', $user->name) }}" required class="input">
                    </div>
                    <div>
                        <label class="label" for="username">Username</label>
                        <input id="username" name="username" value="{{ old('username', $user->username) }}" class="input" placeholder="optional">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label" for="email">Email address</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required class="input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label" for="timezone">Timezone</label>
                        <select id="timezone" name="timezone" class="select">
                            @foreach (['Africa/Lagos' => 'Lagos (WAT)', 'Africa/Accra' => 'Accra (GMT)', 'Africa/Nairobi' => 'Nairobi (EAT)', 'Africa/Johannesburg' => 'Johannesburg (SAST)', 'Europe/London' => 'London (GMT/BST)', 'Europe/Madrid' => 'Madrid (CET)', 'Europe/Paris' => 'Paris (CET)', 'America/New_York' => 'New York (ET)', 'America/Los_Angeles' => 'Los Angeles (PT)', 'Asia/Dubai' => 'Dubai (GST)'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('timezone', $user->timezone) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-5 flex items-center justify-between">
                    <p class="text-[10px] text-slate-500">Member since {{ $user->created_at->format('M Y') }}</p>
                    <button type="submit" class="btn-primary btn-sm">Save changes</button>
                </div>
            </form>

            <form method="POST" action="{{ route('profile.password') }}" class="surface p-5 sm:p-6">
                @csrf
                @method('PUT')
                <div>
                    <h2 class="font-display text-[18px] font-bold text-white">Change password</h2>
                    <p class="mt-1 text-[11px] text-slate-500">Use at least 8 characters with letters and numbers.</p>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-3">
                    <div>
                        <label class="label" for="current_password">Current password</label>
                        <input id="current_password" name="current_password" type="password" required class="input" autocomplete="current-password">
                    </div>
                    <div>
                        <label class="label" for="new_password">New password</label>
                        <input id="new_password" name="password" type="password" required class="input" autocomplete="new-password">
                    </div>
                    <div>
                        <label class="label" for="new_password_confirmation">Confirm new</label>
                        <input id="new_password_confirmation" name="password_confirmation" type="password" required class="input" autocomplete="new-password">
                    </div>
                </div>
                <div class="mt-5 flex justify-end">
                    <button type="submit" class="btn-secondary btn-sm">Update password</button>
                </div>
            </form>

            @include('dashboard.partials.two-factor', ['user' => $user])
            @include('dashboard.partials.responsible-gambling', ['user' => $user])
        </div>

        <aside class="space-y-4">
            <div class="surface p-5 text-center">
                <div class="mx-auto grid h-20 w-20 place-items-center rounded-2xl bg-gradient-to-br from-electric-400/25 to-electric-600/10 text-2xl font-bold text-electric-200 ring-1 ring-electric-400/20">{{ $user->initials() }}</div>
                <p class="mt-3 font-display text-[16px] font-bold text-white">{{ $user->name }}</p>
                <p class="text-[11px] text-slate-500">{{ $user->email }}</p>
                <div class="mt-3 flex justify-center gap-2">
                    <span class="badge border-white/10 bg-white/[0.04] text-slate-400 ring-white/10">{{ $user->role?->name ?? 'Member' }}</span>
                    <span class="badge {{ $user->hasVerifiedEmail() ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20' }}">{{ $user->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}</span>
                </div>
            </div>

            <div class="surface p-5">
                <p class="text-xs font-semibold text-white">Account security</p>
                <p class="mt-2 text-[11px] leading-relaxed text-slate-500">Sessions are protected with Laravel's encrypted cookies. Your role controls access to the admin console. API secrets are encrypted at rest.</p>
                <div class="mt-3 flex flex-col gap-2">
                    <a href="{{ route('account-security.index') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-electric-300">Sign-in activity and sessions <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></a>
                    <a href="{{ route('notification-preferences.edit') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-electric-300">Notification preferences <i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></a>
                    <a href="{{ route('responsible-gambling') }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-electric-300">Responsible play <i data-lucide="arrow-right" class="h-3 w-3"></i></a>
                </div>
            </div>
        </aside>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @include('dashboard.partials.two-factor')
        @include('dashboard.partials.responsible-gambling')
    </div>
@endsection
