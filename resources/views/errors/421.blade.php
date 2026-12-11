@include('errors.partials.page', [
    'code' => 421,
    'title' => 'Misdirected request — Betly',
    'heading' => 'That request reached the wrong server.',
    'message' => 'Try again. If it keeps happening, clear your browser cache or use the main Betly address.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
