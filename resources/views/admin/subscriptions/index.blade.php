@extends('layouts.admin')
@section('title', 'Subscriptions')
@section('content')
    <div class="flex items-end justify-between gap-3"><div><h2 class="font-display text-xl font-bold text-slate-100">Subscriptions</h2><p class="mt-1 text-xs text-slate-500">Grant or cancel access manually.</p></div><a href="{{ route('admin.plans.index') }}" class="btn-secondary btn-sm">Plans</a></div>
    <form method="POST" action="{{ route('admin.subscriptions.grant') }}" class="surface mt-4 grid gap-3 p-4 sm:grid-cols-[1fr_200px_auto] sm:items-end">
        @csrf
        <div><label class="label">User email</label><input name="email" type="email" required class="input"></div>
        <div><label class="label">Plan</label><select name="plan_id" class="select" required>@foreach($plans as $plan)<option value="{{ $plan->id }}">{{ $plan->name }}</option>@endforeach</select></div>
        <button class="btn-primary h-[42px]">Activate</button>
    </form>
    <div class="table-shell mt-4 overflow-x-auto">
        <table class="w-full min-w-[700px] text-left text-xs">
            <thead class="border-b border-[#e8ece7] text-[9px] uppercase tracking-[0.1em] text-slate-500"><tr><th class="px-5 py-3">User</th><th class="px-3 py-3">Plan</th><th class="px-3 py-3">Provider</th><th class="px-3 py-3">Ends</th><th class="px-3 py-3">Status</th><th class="px-5 py-3 text-right">Action</th></tr></thead>
            <tbody class="divide-y divide-[#edf0eb]">
                @forelse($subscriptions as $subscription)
                    <tr><td class="px-5 py-3"><p class="font-semibold text-slate-200">{{ $subscription->user->name }}</p><p class="text-[9px] text-slate-500">{{ $subscription->user->email }}</p></td><td class="px-3 py-3 text-slate-300">{{ $subscription->plan->name }}</td><td class="px-3 py-3 text-slate-500">{{ $subscription->provider }}</td><td class="px-3 py-3 text-slate-500">{{ $subscription->ends_at?->format('d M Y') ?? '—' }}</td><td class="px-3 py-3 text-[#1d7047]">{{ ucfirst($subscription->status) }}</td><td class="px-5 py-3 text-right">@if($subscription->status==='active')<form method="POST" action="{{ route('admin.subscriptions.cancel',$subscription) }}">@csrf<button class="text-[10px] font-semibold text-rose-300">Cancel</button></form>@endif</td></tr>
                @empty
                    <tr><td colspan="6" class="px-5 py-10 text-center text-slate-500">No subscriptions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $subscriptions->links() }}</div>
@endsection
