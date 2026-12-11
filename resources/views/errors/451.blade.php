@include('errors.partials.page', [
    'code' => 451,
    'title' => 'Unavailable for legal reasons — Betly',
    'heading' => 'This content is unavailable here.',
    'message' => 'Access is restricted in your region for legal reasons.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
