@extends('layouts.app')

@section('title', 'Betly Pricing — Free & Pro Football Prediction Plans')
@section('description', 'Compare Betly plans: free access to core football prediction markets or Pro with all 14 markets, value indicators, analysis and up to 20 builder selections.')

@include('partials.meta')

@section('content')
    <div class="shell py-8">
        <div class="rounded-xl bg-[#103d2a] px-5 py-6">
            <p class="text-[9px] font-bold uppercase tracking-[0.14em] text-[#9ebbaa]">Plans</p>
            <h1 class="mt-2 font-display text-[30px] font-bold tracking-[-0.03em] text-[#f7f5ee]">Choose your access</h1>
            <p class="mt-2 max-w-xl text-[12px] leading-relaxed text-[#aec7b8]">Three core markets are free to explore. Pro unlocks the full market board, advanced scorelines and value indicators.</p>
        </div>

        @if ($subscription)
            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#dce7dd] bg-[#edf4ee] px-4 py-3">
                <div>
                    <p class="text-[9px] font-bold uppercase tracking-[0.08em] text-[#1d7047]">Your subscription</p>
                    <p class="mt-1 text-[11px] text-slate-600">
                        {{ $subscription->plan?->name }}
                        @if ($subscription->ends_at)
                            · {{ $subscription->cancel_at_period_end ? 'access ends' : 'renews' }} {{ $subscription->ends_at->format('d M Y H:i') }}
                        @endif
                    </p>
                    @if ($subscription->auto_renew && ! $subscription->cancel_at_period_end)
                        <p class="mt-1 text-[10px] text-slate-500">Auto-renew is on. Cancel any time before the renewal date.</p>
                    @elseif ($subscription->cancel_at_period_end)
                        <p class="mt-1 text-[10px] text-slate-500">Auto-renew is off. You keep access until the date above.</p>
                    @endif
                    <a href="{{ route('dashboard.transactions') }}" class="mt-2 inline-flex items-center gap-1 text-[10px] font-semibold text-[#1d7047] hover:underline">View payment history <span aria-hidden="true">→</span></a>
                </div>
                @if ($subscription->auto_renew && ! $subscription->cancel_at_period_end)
                    <form method="POST" action="{{ route('billing.subscription.cancel') }}">
                        @csrf
                        <button class="btn-secondary btn-sm">Turn off auto-renew</button>
                    </form>
                @endif
            </div>
        @endif

        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            @foreach ($plans as $plan)
                @php $current = $currentPlan?->id === $plan->id; @endphp
                <div class="surface flex flex-col p-5 {{ $plan->slug === 'pro-weekly' ? 'ring-1 ring-[#1f7a4d]' : '' }}">
                    <div class="flex items-center justify-between">
                        <h2 class="font-display text-lg font-bold text-slate-100">{{ $plan->name }}</h2>
                        @if ($plan->slug === 'pro-weekly')
                            <span class="rounded-full bg-[#eef3eb] px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">Popular</span>
                        @endif
                    </div>
                    <p class="mt-2 min-h-[32px] text-[11px] leading-relaxed text-slate-500">{{ $plan->description }}</p>
                    <p class="mt-4 font-display text-2xl font-bold text-slate-100">
                        {{ $plan->isFree() ? 'Free' : $plan->currency.' '.number_format((float) $plan->price) }}
                        @if (! $plan->isFree())<span class="text-[11px] font-medium text-slate-500"> / {{ $plan->billing_period === 'yearly' ? 'year' : ($plan->billing_period === 'weekly' ? 'week' : 'month') }}</span>@endif
                    </p>

                    <ul class="mt-4 flex-1 space-y-1.5 text-[11px] text-slate-500">
                        <li>{{ $plan->hasFeature('advanced_markets') ? 'All 14 markets' : '3 core markets' }}</li>
                        <li>{{ $plan->hasFeature('value_bets') ? 'Value indicators' : 'Basic probabilities' }}</li>
                        <li>Up to {{ $plan->maxBuilderSelections() }} slip selections</li>
                        <li>{{ $plan->hasFeature('full_history') ? 'Full history and analysis' : 'Standard history' }}</li>
                    </ul>

                    <div class="mt-5">
                        @if ($current)
                            <span class="flex h-9 items-center justify-center rounded-lg bg-[#eef3eb] text-[10px] font-bold uppercase tracking-[0.06em] text-[#1d7047]">Current plan</span>
                        @elseif ($plan->isFree())
                            @if (auth()->check() && $subscription)
                                @if ($subscription->cancel_at_period_end)
                                    <span class="btn-secondary btn-sm flex w-full cursor-default items-center justify-center">Free from {{ $subscription->ends_at?->format('d M') ?? 'period end' }}</span>
                                @else
                                    <form method="POST" action="{{ route('billing.checkout', $plan) }}" onsubmit="return confirm('Switch to Free at the end of your paid period? You keep full access until {{ $subscription->ends_at?->format('d M Y') }}.')">
                                        @csrf
                                        <button class="btn-secondary btn-sm w-full">Switch to Free at period end</button>
                                    </form>
                                @endif
                            @else
                                <a href="{{ auth()->check() ? route('home') : route('register') }}" class="btn-secondary btn-sm w-full">Use Free</a>
                            @endif
                        @elseif (auth()->check() && $checkoutConfigured)
                            @if ($subscription)
                                <a href="{{ route('billing.confirm', $plan) }}" class="btn-primary btn-sm flex w-full items-center justify-center">
                                    {{ (float) $plan->price > (float) $currentPlan?->price ? 'Upgrade' : 'Downgrade' }}
                                </a>
                            @else
                                <form method="POST" action="{{ route('billing.checkout', $plan) }}" data-ajax="false">@csrf<button class="btn-primary btn-sm w-full">Upgrade</button></form>
                            @endif
                        @elseif (auth()->check())
                            <span class="btn-secondary btn-sm w-full cursor-default">Checkout not configured</span>
                        @else
                            <a href="{{ route('login') }}" class="btn-primary btn-sm w-full">Sign in to upgrade</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @if ($subscription)
            <p class="mt-3 rounded-lg border border-[#e3ece4] bg-[#f4f8f4] px-3 py-2 text-[10px] leading-relaxed text-[#567061]">
                Changing paid plans takes effect immediately after payment. Unused time is not refunded or credited.
                Switching to Free keeps your current access until the paid period ends.
            </p>
        @endif

        @if (! $checkoutConfigured)
            <p class="mt-3 rounded-lg border border-[#e8dcc1] bg-[#faf6ec] px-3 py-2 text-[10px] text-[#8a6b2a]">Online checkout needs a payment gateway key (Paystack or Bachs). An administrator can activate a plan manually.</p>
        @endif
    </div>
@endsection
