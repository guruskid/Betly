@include('errors.partials.page', [
    'code' => 413,
    'title' => 'Payload too large — Betly',
    'heading' => 'That file or request is too large.',
    'message' => 'Try a smaller file or send less data in one request.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
