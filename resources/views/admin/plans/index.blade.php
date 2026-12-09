@extends('layouts.admin')
@section('title', 'Plans & billing')
@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div><h2 class="font-display text-xl font-bold text-slate-100">Plans & billing</h2><p class="mt-1 text-xs text-slate-500">Free and paid tiers control premium markets and slip limits.</p></div>
        <div class="flex gap-2"><a href="{{ route('admin.subscriptions.index') }}" class="btn-secondary btn-sm">Subscriptions</a><a href="{{ route('admin.plans.create') }}" class="btn-primary btn-sm">Add plan</a></div>
    </div>
    <div class="table-shell mt-4 overflow-x-auto">
        <table class="w-full min-w-[720px] text-left text-xs">
            <thead class="border-b border-[#e8ece7] text-[9px] uppercase tracking-[0.1em] text-slate-500"><tr><th class="px-5 py-3">Plan</th><th class="px-3 py-3">Price</th><th class="px-3 py-3">Period</th><th class="px-3 py-3">Access</th><th class="px-3 py-3">Users</th><th class="px-5 py-3 text-right">Actions</th></tr></thead>
            <tbody class="divide-y divide-[#edf0eb]">
                @foreach ($plans as $plan)
                    <tr>
                        <td class="px-5 py-3"><p class="font-semibold text-slate-200">{{ $plan->name }}</p><p class="text-[9px] text-slate-500">{{ $plan->slug }}</p></td>
                        <td class="px-3 py-3 font-mono text-slate-300">{{ $plan->isFree() ? 'Free' : $plan->currency.' '.number_format((float) $plan->price) }}</td>
                        <td class="px-3 py-3 text-slate-500">{{ ucfirst($plan->billing_period) }}</td>
                        <td class="px-3 py-3 text-slate-500">{{ $plan->hasFeature('advanced_markets') ? 'All markets' : 'Core markets' }} · {{ $plan->maxBuilderSelections() }} picks</td>
                        <td class="px-3 py-3 font-mono text-slate-300">{{ $plan->subscriptions_count }}</td>
                        <td class="px-5 py-3"><div class="flex justify-end gap-1.5"><a href="{{ route('admin.plans.edit', $plan) }}" class="icon-btn h-8 w-8"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>@if(!$plan->is_default && $plan->subscriptions_count===0)<form method="POST" action="{{ route('admin.plans.destroy',$plan) }}" onsubmit="return confirm('Delete plan?')">@csrf @method('DELETE')<button class="icon-btn h-8 w-8 hover:text-rose-300"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button></form>@endif</div></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
