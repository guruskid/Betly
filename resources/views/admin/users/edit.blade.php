@extends('layouts.admin')

@section('title', 'Edit user')

@section('content')
    <div class="mx-auto max-w-3xl">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.users.index') }}" class="icon-btn h-8 w-8"><i data-lucide="arrow-left" class="h-4 w-4"></i></a>
            <div>
                <h2 class="font-display text-[21px] font-bold text-white">Edit {{ $user->name }}</h2>
                <p class="text-[11px] text-slate-500">{{ $user->email }} · joined {{ $user->created_at->format('d M Y') }}</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="mt-5 rounded-xl border border-rose-400/25 bg-rose-500/[0.07] px-4 py-3 text-xs text-rose-200">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.users.update', $user) }}" class="surface mt-5 p-5 sm:p-6">
            @csrf @method('PATCH')
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="name">Name</label>
                    <input id="name" name="name" value="{{ old('name', $user->name) }}" required class="input">
                </div>
                <div>
                    <label class="label" for="username">Username</label>
                    <input id="username" name="username" value="{{ old('username', $user->username) }}" class="input">
                </div>
                <div class="sm:col-span-2">
                    <label class="label" for="email">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required class="input">
                </div>
                <div>
                    <label class="label" for="role_id">Role</label>
                    <select id="role_id" name="role_id" class="select">
                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}" @selected((int) old('role_id', $user->role_id) === $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="label" for="status">Status</label>
                    <select id="status" name="status" class="select">
                        <option value="active" @selected(old('status', $user->status) === 'active')>Active</option>
                        <option value="suspended" @selected(old('status', $user->status) === 'suspended')>Suspended</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="password">New password <span class="font-normal normal-case tracking-normal text-slate-600">optional</span></label>
                    <input id="password" name="password" type="password" class="input" autocomplete="new-password">
                </div>
                <div>
                    <label class="label" for="password_confirmation">Confirm password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" class="input" autocomplete="new-password">
                </div>
            </div>

            <label class="mt-4 flex items-center gap-2 text-xs text-slate-400">
                <input type="checkbox" name="email_verified" value="1" class="h-4 w-4 rounded border-white/20 bg-ink-900 text-electric-500 focus:ring-electric-400/40" @checked($user->hasVerifiedEmail())>
                Email address verified
            </label>

            <div class="mt-6 flex justify-end gap-2">
                <a href="{{ route('admin.users.index') }}" class="btn-ghost btn-sm">Cancel</a>
                <button type="submit" class="btn-primary btn-sm">Save user</button>
            </div>
        </form>
    </div>
@endsection
