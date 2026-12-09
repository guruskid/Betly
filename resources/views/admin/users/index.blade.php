@extends('layouts.admin')

@section('title', 'Users')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-[21px] font-bold text-white">Users</h2>
            <p class="mt-1 text-xs text-slate-500">{{ number_format($users->total()) }} accounts. Manage roles, verification and suspension.</p>
        </div>
        <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap gap-2">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search users" class="input h-9 w-44 text-xs">
            <select name="role" class="select h-9 w-28 text-xs">
                <option value="">All roles</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->slug }}" @selected(($filters['role'] ?? '') === $role->slug)>{{ $role->name }}</option>
                @endforeach
            </select>
            <select name="status" class="select h-9 w-28 text-xs">
                <option value="">Any status</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended</option>
            </select>
            <button class="btn-secondary btn-sm h-9"><i data-lucide="filter" class="h-3.5 w-3.5"></i></button>
        </form>
    </div>

    <div class="table-shell mt-5 overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-xs">
            <thead class="border-b border-white/[0.07] text-[10px] uppercase tracking-[0.12em] text-slate-500">
                <tr>
                    <th class="px-5 py-3 font-semibold">User</th>
                    <th class="px-3 py-3 font-semibold">Role</th>
                    <th class="px-3 py-3 font-semibold">Status</th>
                    <th class="px-3 py-3 font-semibold">Verified</th>
                    <th class="px-3 py-3 font-semibold">Joined</th>
                    <th class="px-5 py-3 text-right font-semibold">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[0.05]">
                @foreach ($users as $user)
                    <tr class="transition hover:bg-white/[0.02]">
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-2.5">
                                <span class="grid h-8 w-8 place-items-center rounded-lg bg-white/[0.05] text-[10px] font-bold text-slate-300">{{ $user->initials() }}</span>
                                <div>
                                    <p class="font-medium text-white">{{ $user->name }}</p>
                                    <p class="text-[10px] text-slate-500">{{ $user->email }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="px-3 py-3"><span class="badge border-white/10 bg-white/[0.04] text-slate-300 ring-white/10">{{ $user->role?->name ?? 'Member' }}</span></td>
                        <td class="px-3 py-3"><span class="badge {{ $user->status === 'active' ? 'border-electric-400/20 bg-electric-400/10 text-electric-300 ring-electric-400/20' : 'border-rose-400/20 bg-rose-400/10 text-rose-300 ring-rose-400/20' }}">{{ ucfirst($user->status) }}</span></td>
                        <td class="px-3 py-3 text-slate-400">{{ $user->email_verified_at?->format('d M Y') ?? '—' }}</td>
                        <td class="px-3 py-3 text-slate-400">{{ $user->created_at->format('d M Y') }}</td>
                        <td class="px-5 py-3 text-right">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('admin.users.edit', $user) }}" class="icon-btn h-8 w-8" title="Edit user"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>
                                @if (! $user->is(auth()->user()))
                                    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" onsubmit="return confirm('Delete this user? This cannot be undone.')">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn h-8 w-8 hover:border-rose-400/30 hover:text-rose-300" title="Delete user"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $users->links() }}</div>
@endsection
