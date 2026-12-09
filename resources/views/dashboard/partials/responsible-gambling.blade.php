<section class="surface p-5 sm:p-6">
    <div>
        <h2 class="font-display text-[18px] font-bold text-white">Responsible play</h2>
        <p class="mt-1 text-[11px] leading-relaxed text-slate-500">Set preferences, acknowledge play risks, or pause all betting-related activity.</p>
    </div>

    <form method="POST" action="{{ route('safety.update') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
        @csrf
        @method('PATCH')
        <div>
            <label for="jurisdiction" class="label">Jurisdiction</label>
            <input id="jurisdiction" name="jurisdiction" value="{{ old('jurisdiction', $user->jurisdiction) }}" maxlength="5" class="input" placeholder="e.g. NG">
        </div>
        <div>
            <label for="play_reminder_minutes" class="label">Reminder interval</label>
            <select id="play_reminder_minutes" name="play_reminder_minutes" class="select">
                @foreach ([0 => 'Off', 15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours'] as $minutes => $label)
                    <option value="{{ $minutes }}" @selected((int) old('play_reminder_minutes', $user->play_reminder_minutes) === $minutes)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <label class="sm:col-span-2 flex items-start gap-2 text-[11px] leading-relaxed text-slate-400">
            <input name="risk_acknowledged" type="checkbox" value="1" required class="mt-0.5">
            <span>I understand that predictions are not guarantees and accept the risks of betting-related activity.</span>
        </label>
        <div class="sm:col-span-2 flex justify-end">
            <button type="submit" class="btn-secondary btn-sm">Save play preferences</button>
        </div>
    </form>

    <div class="my-6 h-px bg-white/[0.07]"></div>

    @if ($user->isSelfExcluded())
        <div class="rounded-xl border border-amber-400/25 bg-amber-400/[0.06] p-4">
            <p class="text-xs font-semibold text-amber-200">Self-exclusion is active</p>
            <p class="mt-1 text-[11px] text-amber-100/65">Betting activity is blocked until {{ $user->self_excluded_until->toDayDateTimeString() }}.</p>
            @if ($user->self_excluded_until->lte(now()->addYears(99)))
                <form method="POST" action="{{ route('safety.self-exclusion-end') }}" class="mt-4 flex flex-col gap-3 sm:flex-row">
                    @csrf
                    <input name="current_password" type="password" required autocomplete="current-password" class="input" placeholder="Current password">
                    <button type="submit" class="btn-secondary btn-sm shrink-0">End temporary exclusion</button>
                </form>
            @endif
        </div>
    @else
        <form method="POST" action="{{ route('safety.self-exclude') }}">
            @csrf
            <label for="duration" class="label">Self-exclude for</label>
            <select id="duration" name="duration" required class="select mt-1">
                <option value="1_day">1 day</option>
                <option value="7_days">7 days</option>
                <option value="30_days">30 days</option>
                <option value="6_months">6 months</option>
                <option value="permanent">Permanently</option>
            </select>
            <label class="mt-3 flex items-start gap-2 text-[11px] leading-relaxed text-slate-400">
                <input name="risk_acknowledged" type="checkbox" value="1" required class="mt-0.5">
                <span>I understand that this immediately blocks betting-slip, booking, checkout and builder activity. Permanent exclusion cannot be reversed.</span>
            </label>
            <button type="submit" class="btn-secondary btn-sm mt-4">Start self-exclusion</button>
        </form>
    @endif
</section>
