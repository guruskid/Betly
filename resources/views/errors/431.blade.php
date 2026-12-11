@include('errors.partials.page', [
    'code' => 431,
    'title' => 'Request headers too large — Betly',
    'heading' => 'The request headers are too large.',
    'message' => 'Clear your browser cookies for this site or try again in a private window.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
