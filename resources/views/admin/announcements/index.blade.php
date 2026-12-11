@extends('layouts.admin')
@section('title', 'Announcements')
@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h2 class="font-display text-xl font-bold text-slate-100">Announcements</h2>
            <p class="mt-1 text-xs text-slate-500">Send a flash notification to the website and mobile app.</p>
        </div>
        <a href="{{ route('admin.announcements.create') }}" class="btn-primary btn-sm">New announcement</a>
    </div>

    <div class="table-shell mt-4 overflow-x-auto">
        <table class="w-full min-w-[760px] text-left text-xs">
            <thead class="border-b border-[#e8ece7] text-[9px] uppercase tracking-[0.1em] text-slate-500">
                <tr><th class="px-5 py-3">Announcement</th><th class="px-3 py-3">Audience</th><th class="px-3 py-3">Window</th><th class="px-3 py-3">Status</th><th class="px-5 py-3 text-right">Actions</th></tr>
            </thead>
            <tbody class="divide-y divide-[#edf0eb]">
                @forelse ($announcements as $announcement)
                    <tr>
                        <td class="px-5 py-3">
                            <p class="font-semibold text-slate-200">{{ $announcement->title }}</p>
                            <p class="mt-0.5 line-clamp-2 max-w-md text-[10px] text-slate-500">{{ $announcement->message }}</p>
                        </td>
                        <td class="px-3 py-3 text-slate-500">{{ ucfirst($announcement->audience) }}</td>
                        <td class="px-3 py-3 text-slate-500">
                            {{ $announcement->starts_at?->format('d M H:i') ?? 'Now' }}
                            →
                            {{ $announcement->ends_at?->format('d M H:i') ?? 'No end' }}
                        </td>
                        <td class="px-3 py-3">
                            <span class="rounded-full px-2 py-0.5 text-[8px] font-bold uppercase tracking-[0.06em] {{ $announcement->is_active ? 'bg-[#eef3eb] text-[#1d7047]' : 'bg-white/5 text-slate-500' }}">{{ $announcement->is_active ? 'Active' : 'Off' }}</span>
                        </td>
                        <td class="px-5 py-3">
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('admin.announcements.edit', $announcement) }}" class="icon-btn h-8 w-8"><i data-lucide="pencil" class="h-3.5 w-3.5"></i></a>
                                <form method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}" onsubmit="return confirm('Delete this announcement?')">
                                    @csrf @method('DELETE')
                                    <button class="icon-btn h-8 w-8 hover:text-rose-300"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-5 py-10 text-center text-slate-500">No announcements yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
