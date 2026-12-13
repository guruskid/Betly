{{--
    Keystone board: the goal markets the model trusts most, screened for a 0-0.

    A light plaque with a brand rail, not a second dark band, so it sits between
    the page header and the fixture table without competing with the header.
    Locked visitors see the ticket sizes and the published record, never a pick
    or a combined figure.

    Note: public/assets/app.css is prebuilt, so only utility classes already in
    that file may be used here.
--}}
@php
    $keystoneTickets = collect($keystone['tickets'] ?? [])
        ->filter(fn ($ticket) => ! empty($ticket['legs']))
        ->values();
    $keystoneRecord = $keystone['record'] ?? [];
    $keystoneLocked = $keystoneTickets->contains(fn ($ticket) => $ticket['locked'] ?? false);
    $keystoneTop = $keystoneTickets->firstWhere('key', 'keystone');
    $keystoneTopProbability = $keystoneTop['combined_probability'] ?? null;
    $slipIds = $slipIds ?? collect((array) session('builder.selections', []))
        ->map(fn ($id): int => (int) $id)
        ->all();
@endphp

@if ($keystoneTickets->isNotEmpty())
    <section class="surface mt-3" aria-labelledby="keystone-heading">
        <div class="flex">
            <div class="w-1 shrink-0 bg-[#1f7a4d]"></div>

            <div class="min-w-0 flex-1 px-4 py-3 sm:px-5">
                <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-lg bg-[#eaf3ec] text-[#1d7047] ring-1 ring-inset ring-[#cfe0d4]">
                            <i data-lucide="sparkles" class="h-3.5 w-3.5"></i>
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-baseline gap-2">
                                <h2 id="keystone-heading" class="text-[11px] font-bold uppercase tracking-[0.14em] text-slate-200">Keystone</h2>
                                <span class="text-[9px] font-semibold uppercase tracking-[0.1em] {{ $keystoneLocked ? 'text-[#8a6b2a]' : 'text-[#1d7047]' }}">
                                    {{ $keystoneLocked ? 'Pro board' : 'Today’s strongest calls' }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">
                                The goal calls the model trusts most in today’s fixtures, screened for a 0–0.
                                A single pick lands near
                                <span class="font-semibold text-slate-300">{{ $keystoneTopProbability !== null ? number_format((float) $keystoneTopProbability, 0) : '95' }}%</span>;
                                each extra leg multiplies the risk down.
                            </p>
                        </div>
                    </div>

                    @if (! empty($keystoneRecord['hit_rate']))
                        <div class="flex shrink-0 items-center gap-4">
                            <div>
                                <p class="font-mono text-[8px] font-semibold uppercase tracking-[0.12em] text-slate-500">Settled hit rate</p>
                                <p class="mt-1 text-[15px] font-bold leading-none tabular text-[#1d7047]">{{ number_format((float) $keystoneRecord['hit_rate'], 1) }}%</p>
                            </div>
                            <span class="h-7 w-px bg-[#e2e6e0]"></span>
                            <div>
                                <p class="font-mono text-[8px] font-semibold uppercase tracking-[0.12em] text-slate-500">Settled</p>
                                <p class="mt-1 text-[15px] font-bold leading-none tabular text-slate-200">{{ number_format((int) $keystoneRecord['settled']) }}</p>
                            </div>
                        </div>
                    @endif
                </div>

                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    @foreach ($keystoneTickets as $ticket)
                        <div @class([
                            'rounded-lg border px-3 py-2',
                            'border-[#cfe0d4] bg-[#f5faf6]' => $ticket['combined_probability'] !== null,
                            'border-[#e8ece7] bg-[#fafcf9]' => $ticket['combined_probability'] === null,
                        ])>
                            <p class="font-mono text-[8px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ $ticket['label'] }}</p>
                            @if ($ticket['combined_probability'] !== null)
                                <div class="mt-1 flex items-baseline gap-1">
                                    <span class="text-[21px] font-bold leading-none tabular text-[#1d7047]">{{ number_format((float) $ticket['combined_probability'], 1) }}</span>
                                    <span class="text-[10px] font-semibold text-[#1d7047]">%</span>
                                    <span class="ml-auto font-mono text-[8px] uppercase tracking-[0.08em] text-slate-500">combined chance</span>
                                </div>
                            @elseif ($ticket['locked'] ?? false)
                                <div class="mt-1 flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1 rounded-[5px] border border-[#d9ded7] bg-[#f7f7f2] px-1.5 py-0.5 font-mono text-[8px] font-bold uppercase tracking-[0.06em] text-[#8a6b2a]">
                                        <i data-lucide="lock" class="h-2.5 w-2.5"></i> Pro
                                    </span>
                                    <span class="font-mono text-[8px] uppercase tracking-[0.08em] text-slate-500">{{ $ticket['size'] }} {{ \Illuminate\Support\Str::plural('leg', $ticket['size']) }}</span>
                                </div>
                            @else
                                <div class="mt-1 flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-medium text-slate-500">Not enough priced picks today</span>
                                    <span class="font-mono text-[8px] uppercase tracking-[0.08em] text-slate-500">{{ count($ticket['legs']) }}/{{ $ticket['size'] }}</span>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if (! $keystoneLocked && ! empty($keystone['picks']))
                    <ul class="mt-3 grid gap-x-4 gap-y-1 border-t border-[#e8ece7] pt-2 sm:grid-cols-2">
                        @foreach (array_slice($keystone['picks'], 0, 6) as $leg)
                            <li class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate text-[11px] font-semibold text-slate-200">{{ $leg['fixture_label'] }}</p>
                                    <p class="truncate font-mono text-[8px] uppercase tracking-[0.06em] text-slate-500">
                                        {{ $leg['market_name'] }} · {{ $leg['outcome_label'] }}
                                        @if (! empty($leg['bookmakers']))
                                            · <span class="text-[#1d7047]" title="{{ implode(', ', $leg['bookmakers']) }}">{{ count($leg['bookmakers']) }}/{{ $leg['bookmakers_checked'] }} bookmakers</span>
                                        @endif
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-2">
                                    <span class="text-[12px] font-bold tabular text-[#1d7047]">{{ number_format((float) $leg['probability'], 1) }}%</span>
                                    @if (in_array($leg['prediction_id'], $slipIds, true))
                                        <span class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#edf4ee] px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047]" title="{{ $leg['outcome_label'] }} is in your slip">
                                            <i data-lucide="check" class="h-2.5 w-2.5"></i> Added
                                        </span>
                                    @elseif ($leg['can_add'])
                                        <form method="POST" action="{{ route('builder.add', $leg['prediction_id']) }}" data-builder-add>
                                            @csrf
                                            <button type="submit" class="inline-flex items-center gap-1 rounded-md border border-[#cfe0d4] bg-[#f5faf6] px-1.5 py-0.5 text-[8px] font-bold uppercase tracking-[0.04em] text-[#1d7047] transition hover:border-[#1f7a4d] hover:bg-[#e9f3ec]" title="Add {{ $leg['outcome_label'] }} to slip">
                                                <i data-lucide="plus" class="h-2.5 w-2.5"></i> Add
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-[#e8ece7] pt-2">
                    <p class="text-[9px] text-slate-500">{{ $keystone['disclaimer'] ?? 'Probabilities, not guarantees.' }}</p>
                    @if ($keystoneLocked)
                        <a href="{{ route('pricing') }}" class="btn-primary btn-sm">
                            Unlock Keystone with Pro
                            <i data-lucide="arrow-right" class="h-3 w-3"></i>
                        </a>
                    @else
                        <a href="{{ route('predictions.index', ['market' => 'over_under_0_5']) }}" class="btn-secondary btn-sm">
                            See the goal board
                            <i data-lucide="arrow-right" class="h-3 w-3"></i>
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endif
