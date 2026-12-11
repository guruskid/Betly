@include('errors.partials.page', [
    'code' => 506,
    'title' => 'Variant also negotiates — Betly',
    'heading' => 'The response format could not be chosen.',
    'message' => 'The server found a configuration loop while choosing a response format. Please try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
