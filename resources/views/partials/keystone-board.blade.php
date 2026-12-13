{{--
    Keystone board: the goal markets the model trusts most, screened for a 0-0.
    The combined figure is the product of the legs, printed honestly.
--}}
@php
    $keystoneTickets = collect($keystone['tickets'] ?? [])
        ->filter(fn ($ticket) => ! empty($ticket['legs']));
    $keystoneRecord = $keystone['record'] ?? [];
    $keystoneLocked = $keystoneTickets->contains(fn ($ticket) => $ticket['locked'] ?? false);
@endphp

@if ($keystoneTickets->isNotEmpty())
    <section class="surface mt-3 overflow-hidden" aria-labelledby="keystone-heading">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#e8ece7] bg-[#fafcf9] px-4 py-2.5">
            <div class="flex items-center gap-2">
                <span class="grid h-5 w-5 place-items-center rounded-md bg-[#1f7a4d] text-white">
                    <i data-lucide="diamond" class="h-3 w-3"></i>
                </span>
                <h2 id="keystone-heading" class="text-[10px] font-bold uppercase tracking-[0.12em] text-slate-200">Keystone</h2>
                <span class="hidden text-[9px] text-slate-500 sm:inline">The goal calls the model trusts most, screened for a 0–0.</span>
            </div>
            @if (! empty($keystoneRecord['hit_rate']))
                <p class="font-mono text-[9px] uppercase tracking-[0.08em] text-slate-500">
                    {{ $keystoneRecord['hit_rate'] }}% · {{ number_format($keystoneRecord['settled']) }} settled
                </p>
            @endif
        </div>

        <div class="grid gap-2 p-3 sm:grid-cols-3">
            @foreach ($keystoneTickets as $ticket)
                <div class="rounded-xl border border-[#e8ece7] bg-white p-3">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-[9px] font-bold uppercase tracking-[0.1em] text-slate-500">{{ $ticket['label'] }}</p>
                        @if ($ticket['combined_probability'] !== null)
                            <p class="text-[17px] font-bold tabular text-[#1d7047]">{{ number_format((float) $ticket['combined_probability'], 1) }}%</p>
                        @else
                            <span class="inline-flex items-center gap-1 rounded-md border border-[#d9ded7] bg-[#f7f7f2] px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]">
                                <i data-lucide="lock" class="h-2.5 w-2.5"></i> Pro
                            </span>
                        @endif
                    </div>
                    <p class="mt-1 text-[9px] text-slate-500">{{ $ticket['size'] }} {{ \Illuminate\Support\Str::plural('leg', $ticket['size']) }} · combined chance</p>

                    @if (! ($ticket['locked'] ?? false))
                        <ul class="mt-2 space-y-1.5">
                            @foreach ($ticket['legs'] as $leg)
                                <li class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <p class="truncate text-[10.5px] font-semibold text-slate-200">{{ $leg['fixture_label'] }}</p>
                                        <p class="truncate text-[8.5px] text-slate-500">
                                            {{ $leg['market_name'] }} · {{ $leg['outcome_label'] }}
                                            @if ($leg['bookmaker_listed'])
                                                <span class="text-[#1d7047]">· priced</span>
                                            @endif
                                        </p>
                                    </div>
                                    <span class="shrink-0 text-[10px] font-bold tabular text-[#1d7047]">{{ number_format((float) $leg['probability'], 1) }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-2 text-[10px] leading-relaxed text-slate-500">Goal markets are part of Pro. Unlock the picks and their combined chance.</p>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[#e8ece7] px-4 py-2">
            <p class="text-[9px] text-slate-500">{{ $keystone['disclaimer'] ?? 'Probabilities, not guarantees.' }}</p>
            @if ($keystoneLocked)
                <a href="{{ route('pricing') }}" class="text-[10px] font-semibold text-[#1d7047] hover:underline">Unlock Keystone with Pro</a>
            @endif
        </div>
    </section>
@endif
