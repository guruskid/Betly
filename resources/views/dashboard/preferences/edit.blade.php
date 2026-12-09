@extends('layouts.dashboard')

@section('title', 'Notification preferences')

@section('dashboard')
    <form method="POST" action="{{ route('notification-preferences.update') }}" class="surface mx-auto max-w-3xl p-5 sm:p-6">
        @csrf
        @method('PATCH')

        <div>
            <p class="kicker">Preferences</p>
            <h1 class="mt-2 font-display text-xl font-bold text-white">Notifications</h1>
            <p class="mt-1 text-xs text-slate-500">Choose the updates that are useful to you and when your daily digest arrives.</p>
        </div>

        <div class="mt-6 divide-y divide-white/[0.06]">
            @foreach ([
                'email_predictions' => ['Prediction emails', 'Get an email when a prediction is published.'],
                'email_results' => ['Result emails', 'Get an email when a prediction settles.'],
                'email_digest' => ['Daily digest', 'Receive a daily summary of picks matching your follows and watchlist.'],
                'push_predictions' => ['Prediction push alerts', 'Allow browser alerts for published predictions.'],
                'push_results' => ['Result push alerts', 'Allow browser alerts when predictions settle.'],
                'responsible_play_reminders' => ['Responsible play reminders', 'Receive the responsible-play reminders configured for your account.'],
            ] as $field => [$label, $description])
                <label class="flex cursor-pointer items-center justify-between gap-5 py-4" for="{{ $field }}">
                    <span>
                        <span class="block text-xs font-semibold text-white">{{ $label }}</span>
                        <span class="mt-1 block text-[11px] text-slate-500">{{ $description }}</span>
                    </span>
                    <input type="hidden" name="{{ $field }}" value="0">
                    <input id="{{ $field }}" name="{{ $field }}" type="checkbox" value="1"
                        @checked((bool) old($field, $preferences->$field))
                        class="h-4 w-4 rounded border-white/15 bg-slate-900 text-electric-400">
                </label>
            @endforeach
        </div>

        <div class="mt-4 max-w-xs">
            <label class="label" for="digest_hour">Digest hour</label>
            <select id="digest_hour" name="digest_hour" class="select">
                @for ($hour = 0; $hour < 24; $hour++)
                    <option value="{{ $hour }}" @selected((int) old('digest_hour', $preferences->digest_hour) === $hour)>
                        {{ str_pad((string) $hour, 2, '0', STR_PAD_LEFT) }}:00 (your timezone)
                    </option>
                @endfor
            </select>
            <p class="mt-1 text-[10px] text-slate-500">Your timezone is {{ auth()->user()->timezone }}.</p>
        </div>

        <div class="mt-6 flex justify-end">
            <button type="submit" class="btn-primary btn-sm">Save preferences</button>
        </div>
    </form>

    @include('dashboard.partials.push-notifications')
@endsection
