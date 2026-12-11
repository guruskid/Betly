@include('errors.partials.page', [
    'code' => 508,
    'title' => 'Loop detected — Betly',
    'heading' => 'The request looped while processing.',
    'message' => 'The server stopped a repeating request. Refresh and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Refresh',
])
