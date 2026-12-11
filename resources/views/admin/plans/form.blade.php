@extends('layouts.admin')
@section('title', $plan->exists ? 'Edit plan' : 'Add plan')
@php $features = $plan->features ?? []; $period = old('billing_period', $plan->billing_period ?? 'monthly'); @endphp
@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex items-center gap-3"><a href="{{ route('admin.plans.index') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a><h2 class="font-display text-xl font-bold text-slate-100">{{ $plan->exists ? 'Edit plan' : 'Add plan' }}</h2></div>
        @if($errors->any())<div class="mt-4 rounded-lg border border-[#e3c6c6] bg-[#fbf4f4] px-4 py-3 text-xs text-rose-300">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ $plan->exists ? route('admin.plans.update',$plan) : route('admin.plans.store') }}" class="surface mt-4 grid gap-3 p-5 sm:grid-cols-2">
            @csrf @if($plan->exists())@method('PATCH')@endif
            <div><label class="label">Name</label><input name="name" value="{{ old('name',$plan->name) }}" required class="input"></div>
            <div><label class="label">Slug</label><input name="slug" value="{{ old('slug',$plan->slug) }}" class="input font-mono text-xs"></div>
            <div class="sm:col-span-2"><label class="label">Description</label><input name="description" value="{{ old('description',$plan->description) }}" class="input"></div>
            <div><label class="label">Price</label><input name="price" type="number" step="0.01" value="{{ old('price',$plan->price ?? 0) }}" class="input"></div>
            <div><label class="label">Currency</label><input name="currency" value="{{ old('currency',$plan->currency ?? 'NGN') }}" class="input"></div>
            <div><label class="label">Period</label><select name="billing_period" class="select"><option value="forever" @selected($period==='forever')>Forever</option><option value="weekly" @selected($period==='weekly')>Weekly</option><option value="monthly" @selected($period==='monthly')>Monthly</option><option value="yearly" @selected($period==='yearly')>Yearly</option></select></div>
            <div><label class="label">Sort order</label><input name="sort_order" type="number" value="{{ old('sort_order',$plan->sort_order ?? 0) }}" class="input"></div>
            <div><label class="label">Paystack plan code</label><input name="paystack_plan_code" value="{{ old('paystack_plan_code',$plan->gatewayPriceId('paystack')) }}" placeholder="PLN_..." class="input font-mono text-xs"></div>
            <div><label class="label">Bachs product ID (USD only)</label><input name="bachs_product_id" value="{{ old('bachs_product_id',$plan->gatewayPriceId('bachs')) }}" placeholder="prod_..." class="input font-mono text-xs"></div>
            <div><label class="label">Max slip selections</label><input name="max_builder_selections" type="number" min="1" max="20" value="{{ old('max_builder_selections',$features['max_builder_selections'] ?? 3) }}" class="input"></div>
            <div class="sm:col-span-2 flex flex-wrap gap-4 border-t border-[#e8ece7] pt-3">
                @foreach(['advanced_markets'=>'All markets','value_bets'=>'Value indicators','full_history'=>'Full history','is_active'=>'Active','is_default'=>'Default plan'] as $key=>$label)
                    <label class="flex items-center gap-2 text-xs text-slate-500"><input type="checkbox" name="{{ $key }}" value="1" class="h-4 w-4 rounded border-[#d9ded7] text-[#1f7a4d]" @checked($key==='is_active' ? ($plan->is_active ?? true) : ($features[$key] ?? false))> {{ $label }}</label>
                @endforeach
            </div>
            <div class="sm:col-span-2 flex justify-end"><button class="btn-primary btn-sm">Save plan</button></div>
        </form>
    </div>
@endsection
