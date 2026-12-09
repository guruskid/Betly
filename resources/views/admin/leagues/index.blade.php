@extends('layouts.admin')

@section('title', 'Leagues')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Leagues</h2>
            <p class="mt-1 text-xs text-slate-500">Manage competitions, display priority and active status.</p>
        </div>
        <a href="{{ route('admin.leagues.create') }}" class="btn-primary btn-sm"><i data-lucide="plus" class="h-3.5 w-3.5"></i> Add league</a>
    </div>

    <div class="table-shell mt-5 overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">League</th>
                    <th class="px-3 py-3 font-semibold">Country</th>
                    <th class="px-3 py-3 text-center font-semibold">Season</th>
                    <th class="px-3 py-3 text-center font-semibold">Fixtures</th>
                    <th class="px-3 py-3 text-center font-semibold">Priority</th>
                    <th class="px-3 py-3 text-center font-semibold">Active</th>
                    <th class="px-5 py-3 text-right font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @forelse ($leagues as $league)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2.5">
                                @if ($league->logo_url)<img src="{{ $league->logo_url }}" alt="" class="h-6 w-6 rounded object-contain">@endif
                                <div>
                                    <p class="font-medium text-white">{{ $league->name }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $league->short_name }} @if($league->provider_id) · API {{ $league->provider_id }} @endif</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-3 text-slate-400">{{ $league->country ?? '—' }}</td>
                        <td class="px-3 py-3 text-center text-slate-400">{{ $league->season ?? '—' }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $league->fixtures_count }}</td>
                        <td class="px-3 py-3 text-center font-mono text-slate-300">{{ $league->priority }}</td>
                        <td class="px-3 py-3 text-center"><span class="badge {{ $league->is_active ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-white/10 bg-white/[0.04] text-slate-400 ring-white/10' }}">{{ $league->is_active ? 'Active' : 'Off' }}</span></td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('admin.leagues.edit', $league) }}" class="icon-btn h-8 w-8" title="Edit"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>
                                <form method="POST" action="{{ route('admin.leagues.destroy', $league) }}" onsubmit="return confirm('Delete this league?')">
                                    @csrf @method('DELETE')
                                    <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" title="Delete"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-5 py-10 text-center text-slate-500">No leagues yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $leagues->links() }}</div>
@endsection
