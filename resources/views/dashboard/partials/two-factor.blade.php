<section class="surface p-5 sm:p-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="font-display text-[18px] font-bold text-white">Two-factor authentication</h2>
            <p class="mt-1 text-[11px] leading-relaxed text-slate-500">Require an authenticator code when you sign in, including from an administrator account.</p>
        </div>
        <span class="badge {{ $user->hasTwoFactorEnabled() ? 'border-electric-400/20 bg-electric-400/10 text-electric-300' : 'border-white/10 bg-white/[0.04] text-slate-400' }}">
            {{ $user->hasTwoFactorEnabled() ? 'Enabled' : 'Disabled' }}
        </span>
    </div>

    @if (session('two_factor_recovery_codes'))
        <div class="mt-4 rounded-xl border border-amber-400/25 bg-amber-400/[0.06] p-4">
            <p class="text-xs font-semibold text-amber-200">Save these recovery codes now</p>
            <p class="mt-1 text-[11px] text-amber-100/60">Each code can be used once and will not be shown again.</p>
            <div class="mt-3 grid grid-cols-2 gap-2 font-mono text-xs text-amber-100 sm:grid-cols-4">
                @foreach (session('two_factor_recovery_codes') as $recoveryCode)
                    <code>{{ $recoveryCode }}</code>
                @endforeach
            </div>
        </div>
    @endif

    @if ($user->hasTwoFactorEnabled())
        <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-5 flex flex-col gap-3 sm:flex-row">
            @csrf
            <input name="current_password" type="password" required autocomplete="current-password" class="input" placeholder="Current password">
            <button type="submit" class="btn-secondary btn-sm shrink-0">Disable 2FA</button>
        </form>
    @else
        <a href="{{ route('two-factor.setup') }}" class="btn-primary btn-sm mt-5">Set up authenticator</a>
    @endif
</section>
