@extends('layouts.dashboard')

@section('title', 'Payment history')

@php
    $statusStyles = [
        'completed' => 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20',
        'pending' => 'border-amber-400/20 bg-amber-400/10 text-amber-300 ring-amber-400/20',
        'failed' => 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20',
        'cancelled' => 'border-slate-400/20 bg-white/[0.04] text-slate-400 ring-white/10',
        'refunded' => 'border-sky-400/20 bg-sky-400/10 text-sky-300 ring-sky-400/20',
    ];
    $statusLabels = [
        'completed' => 'Paid',
        'pending' => 'Pending',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
        'refunded' => 'Refunded',
    ];
    $gatewayLabels = [
        'paystack' => 'Paystack',
        'bachs' => 'Bachs',
    ];
@endphp

@section('dashboard')
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Total paid" :value="'₦' . number_format($summary['spent'], 2)" icon="wallet" tone="electric" :note="$summary['payments'] . ' confirmed payment' . ($summary['payments'] === 1 ? '' : 's')" />
        <x-stat-card label="Pending" :value="number_format($summary['pending'])" icon="clock" tone="amber" note="Awaiting gateway confirmation" />
        <x-stat-card label="Last payment" :value="$summary['last_paid'] ? \Illuminate\Support\Carbon::parse($summary['last_paid'])->format('d M Y') : '—'" icon="calendar-check" tone="sky" :note="$summary['last_paid'] ? \Illuminate\Support\Carbon::parse($summary['last_paid'])->format('H:i') : 'No confirmed payments yet'" />
    </div>

    <div class="mt-6 surface overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-white/[0.07] p-5 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h2 class="font-display text-[18px] font-bold text-white">Transaction history</h2>
                <p class="mt-1 text-[11px] text-slate-500">Every checkout, its plan, amount, reference and gateway status. Receipts are immutable.</p>
            </div>
            <form method="GET" action="{{ route('dashboard.transactions') }}" class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-end">
                <div>
                    <label class="label" for="tx-status">Status</label>
                    <select id="tx-status" name="status" class="select h-9 text-xs">
                        <option value="">All</option>
                        @foreach ($statusLabels as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="tx-from">From</label>
                    <input id="tx-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input h-9 text-xs">
                </div>
                <div>
                    <label class="label" for="tx-to">To</label>
                    <input id="tx-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input h-9 text-xs">
                </div>
                <div class="col-span-2 flex items-end gap-2 sm:col-span-1">
                    <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i> Apply</button>
                    @if (array_filter($filters))
                        <a href="{{ route('dashboard.transactions') }}" class="btn-ghost btn-sm h-9">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        @if ($transactions->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] text-left text-xs">
                    <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                        <tr>
                            <th class="px-5 py-3 font-semibold">Reference</th>
                            <th class="px-3 py-3 font-semibold">Plan</th>
                            <th class="px-3 py-3 font-semibold">Gateway</th>
                            <th class="px-3 py-3 text-right font-semibold">Amount</th>
                            <th class="px-3 py-3 font-semibold">Date</th>
                            <th class="px-5 py-3 text-right font-semibold">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.05]">
                        @foreach ($transactions as $transaction)
                            <tr class="transition hover:bg-white/[0.02] {{ $highlight && $highlight->id === $transaction->id ? 'bg-electric-400/[0.06]' : '' }}">
                                <td class="px-5 py-3.5">
                                    <p class="font-mono text-[11px] text-slate-200">{{ $transaction->reference }}</p>
                                    @if ($transaction->completed_at)
                                        <p class="mt-0.5 text-[10px] text-slate-500">Confirmed {{ $transaction->completed_at->format('d M Y, H:i') }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-3.5 text-slate-300">{{ $transaction->plan?->name ?? 'Removed plan' }}</td>
                                <td class="px-3 py-3.5 text-slate-400">{{ $gatewayLabels[$transaction->gateway] ?? ucfirst($transaction->gateway) }}</td>
                                <td class="px-3 py-3.5 text-right font-mono font-semibold text-white">{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</td>
                                <td class="px-3 py-3.5 text-slate-400">{{ $transaction->created_at?->format('d M Y, H:i') }}</td>
                                <td class="px-5 py-3.5 text-right">
                                    <span class="badge {{ $statusStyles[$transaction->status] ?? 'border-slate-400/20 bg-white/[0.04] text-slate-400 ring-white/10' }}">
                                        {{ $statusLabels[$transaction->status] ?? ucfirst($transaction->status) }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $transactions->links() }}</div>
        @else
            <x-empty-state class="border-0 bg-transparent" icon="receipt" title="No transactions yet" description="When you upgrade to Pro, every checkout and receipt appears here." action-label="View plans" :action-url="route('pricing')" />
        @endif
    </div>

    @if ($highlight)
        <div
            x-data="{ open: true }"
            x-show="open"
            x-cloak
            class="fixed inset-0 z-[90] flex items-end justify-center bg-black/60 p-4 backdrop-blur-sm sm:items-center"
            x-transition.opacity
            @keydown.escape.window="open = false"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-white/[0.08] bg-ink-900 shadow-2xl" @click.outside="open = false">
                <div class="flex flex-col items-center px-6 pt-7 text-center">
                    <span class="grid h-14 w-14 place-items-center rounded-full bg-electric-400/15 text-electric-300 ring-1 ring-electric-400/25">
                        <i data-lucide="check" class="h-7 w-7"></i>
                    </span>
                    <h3 class="mt-4 font-display text-xl font-bold text-white">Payment confirmed</h3>
                    <p class="mt-1 text-[12px] text-slate-500">Your {{ $highlight->plan?->name ?? 'Pro' }} plan is active.</p>

                    <dl class="mt-5 w-full space-y-2 rounded-xl border border-white/[0.07] bg-white/[0.02] p-4 text-left text-[11px]">
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Amount</dt>
                            <dd class="font-mono font-semibold text-white">{{ $highlight->currency }} {{ number_format((float) $highlight->amount, 2) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Plan</dt>
                            <dd class="text-slate-200">{{ $highlight->plan?->name ?? 'Pro' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Reference</dt>
                            <dd class="truncate font-mono text-slate-300">{{ $highlight->reference }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-slate-500">Paid</dt>
                            <dd class="text-slate-300">{{ $highlight->completed_at?->format('d M Y, H:i') }}</dd>
                        </div>
                    </dl>
                </div>
                <div class="flex gap-2 p-5 pt-4">
                    <a href="{{ route('predictions.index') }}" class="btn-secondary btn-sm flex-1">Start exploring</a>
                    <button type="button" class="btn-primary btn-sm flex-1" @click="open = false; window.history.replaceState(null, '', window.location.pathname)">Done</button>
                </div>
            </div>
        </div>
    @endif
@endsection
