@include('errors.partials.page', [
    'code' => 500,
    'title' => 'Server error — Betly',
    'heading' => 'Something broke on our side.',
    'message' => 'The error has been logged. Please try again. If it persists, the AI engine or database may be temporarily unavailable.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Return home',
])
