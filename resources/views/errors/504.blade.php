@include('errors.partials.page', [
    'code' => 504,
    'title' => 'Gateway timeout — Betly',
    'heading' => 'An upstream service took too long.',
    'message' => 'A service Betly depends on did not respond in time. Please try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
