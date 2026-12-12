@extends('layouts.admin')

@section('title', 'Revenue')

@php
    $statusStyles = [
        'completed' => 'text-electric-300',
        'pending' => 'text-amber-300',
        'failed' => 'text-rose-300',
        'cancelled' => 'text-slate-500',
        'refunded' => 'text-sky-300',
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
    $monthlyMax = max(1.0, (float) $monthly->max('revenue'));
@endphp

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[25px] font-bold text-white">Revenue</h2>
            <p class="mt-1 text-xs text-slate-500">Confirmed payments, plan mix and every checkout in one place.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.subscriptions.index') }}" class="btn-secondary btn-sm"><i data-lucide="repeat" class="h-3.5 w-3.5"></i> Subscriptions</a>
            <a href="{{ route('admin.plans.index') }}" class="btn-primary btn-sm"><i data-lucide="credit-card" class="h-3.5 w-3.5"></i> Manage plans</a>
        </div>
    </div>

    <div class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Confirmed revenue" :value="'₦' . number_format($stats['total'], 2)" icon="wallet" :note="$stats['completed'] . ' completed payment' . ($stats['completed'] === 1 ? '' : 's')" />
        <x-stat-card label="This month" :value="'₦' . number_format($stats['month'], 2)" icon="calendar-days" tone="sky" :note="'₦' . number_format($stats['week'], 2) . ' this week · ₦' . number_format($stats['today'], 2) . ' today'" />
        <x-stat-card label="Active subscriptions" :value="number_format($stats['active_subscriptions'])" icon="users" tone="electric" :note="'Average order ₦' . number_format($stats['average'], 2)" />
        <x-stat-card label="Awaiting payment" :value="number_format($stats['pending'])" icon="clock" tone="amber" :note="$stats['failed'] . ' failed or cancelled'" />
    </div>

    <div class="mt-5 grid gap-5 xl:grid-cols-[1.4fr_0.6fr]">
        <div class="surface p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-display text-[16px] font-bold text-white">Revenue by month</h3>
                    <p class="mt-0.5 text-[10px] text-slate-500">Confirmed payments over the last six months.</p>
                </div>
                <span class="font-mono text-[10px] text-slate-500">NGN</span>
            </div>
            <div class="mt-5 flex h-48 items-end gap-2 sm:gap-4">
                @foreach ($monthly as $month)
                    <div class="flex min-w-0 flex-1 flex-col items-center gap-2">
                        <span class="font-mono text-[9px] text-slate-500">{{ $month['revenue'] > 0 ? '₦' . number_format($month['revenue'] / 1000, 0) . 'k' : '—' }}</span>
                        <div class="flex w-full flex-1 items-end">
                            <div class="w-full rounded-t-md bg-gradient-to-t from-electric-600 to-electric-400 transition-all" style="height: {{ max(2, round(($month['revenue'] / $monthlyMax) * 100)) }}%" title="₦{{ number_format($month['revenue'], 2) }}"></div>
                        </div>
                        <span class="truncate text-[9px] font-medium text-slate-500">{{ $month['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="surface overflow-hidden">
            <div class="border-b border-white/[0.07] p-5">
                <h3 class="font-display text-[16px] font-bold text-white">Plan mix</h3>
                <p class="mt-0.5 text-[10px] text-slate-500">Confirmed revenue by plan.</p>
            </div>
            <div class="divide-y divide-white/[0.05]">
                @forelse ($byPlan as $row)
                    <div class="flex items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-slate-200">{{ $row['plan'] }}</p>
                            <p class="text-[10px] text-slate-500">{{ $row['transactions'] }} payment{{ $row['transactions'] === 1 ? '' : 's' }}</p>
                        </div>
                        <span class="font-mono text-[11px] font-semibold text-white">₦{{ number_format($row['revenue'], 2) }}</span>
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-xs text-slate-500">No confirmed payments yet.</p>
                @endforelse
            </div>
        </div>
    </div>

    <div class="surface mt-5 overflow-hidden">
        <div class="flex flex-col gap-3 border-b border-white/[0.07] p-5 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h3 class="font-display text-[16px] font-bold text-white">Transactions</h3>
                <p class="mt-0.5 text-[10px] text-slate-500">All checkouts, including pending and failed attempts.</p>
            </div>
            <form method="GET" action="{{ route('admin.revenue') }}" class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-end">
                <div class="col-span-2 sm:col-span-1">
                    <label class="label" for="rev-q">Search</label>
                    <input id="rev-q" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Reference, name or email" class="input h-9 text-xs sm:w-52">
                </div>
                <div>
                    <label class="label" for="rev-status">Status</label>
                    <select id="rev-status" name="status" class="select h-9 text-xs">
                        <option value="">All</option>
                        @foreach ($statusLabels as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="rev-plan">Plan</label>
                    <select id="rev-plan" name="plan" class="select h-9 text-xs">
                        <option value="">All plans</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) ($filters['plan'] ?? '') === (string) $plan->id)>{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="rev-from">From</label>
                    <input id="rev-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="input h-9 text-xs">
                </div>
                <div>
                    <label class="label" for="rev-to">To</label>
                    <input id="rev-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="input h-9 text-xs">
                </div>
                <div class="flex items-end gap-2">
                    <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i> Apply</button>
                    @if (array_filter($filters))
                        <a href="{{ route('admin.revenue') }}" class="btn-ghost btn-sm h-9">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-xs">
                <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Reference</th>
                        <th class="px-3 py-3 font-semibold">Customer</th>
                        <th class="px-3 py-3 font-semibold">Plan</th>
                        <th class="px-3 py-3 font-semibold">Gateway</th>
                        <th class="px-3 py-3 text-right font-semibold">Amount</th>
                        <th class="px-3 py-3 font-semibold">Created</th>
                        <th class="px-3 py-3 font-semibold">Confirmed</th>
                        <th class="px-5 py-3 text-right font-semibold">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-white/[0.05]">
                    @forelse ($transactions as $transaction)
                        <tr class="transition hover:bg-white/[0.02]">
                            <td class="px-5 py-3.5 font-mono text-[10px] text-slate-300">{{ $transaction->reference }}</td>
                            <td class="px-3 py-3.5">
                                <p class="font-medium text-slate-200">{{ $transaction->user?->name ?? 'Deleted user' }}</p>
                                <p class="text-[10px] text-slate-500">{{ $transaction->user?->email }}</p>
                            </td>
                            <td class="px-3 py-3.5 text-slate-300">{{ $transaction->plan?->name ?? 'Removed plan' }}</td>
                            <td class="px-3 py-3.5 text-slate-400">{{ $gatewayLabels[$transaction->gateway] ?? ucfirst($transaction->gateway) }}</td>
                            <td class="px-3 py-3.5 text-right font-mono font-semibold text-white">{{ $transaction->currency }} {{ number_format((float) $transaction->amount, 2) }}</td>
                            <td class="px-3 py-3.5 text-slate-400">{{ $transaction->created_at?->format('d M Y, H:i') }}</td>
                            <td class="px-3 py-3.5 text-slate-400">{{ $transaction->completed_at?->format('d M Y, H:i') ?? '—' }}</td>
                            <td class="px-5 py-3.5 text-right">
                                <span class="badge {{ $statusStyles[$transaction->status] ?? 'text-slate-500' }}">{{ $statusLabels[$transaction->status] ?? ucfirst($transaction->status) }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center text-slate-500">No transactions match these filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-col gap-3 border-t border-white/[0.07] px-5 py-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-[10px] text-slate-500">{{ $transactions->total() }} transaction{{ $transactions->total() === 1 ? '' : 's' }} · {{ $transactions->firstItem() ?? 0 }}–{{ $transactions->lastItem() ?? 0 }} shown</p>
            {{ $transactions->links() }}
        </div>
    </div>
@endsection
