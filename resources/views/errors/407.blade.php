@include('errors.partials.page', [
    'code' => 407,
    'title' => 'Proxy authentication required — Betly',
    'heading' => 'Your network needs authentication.',
    'message' => 'The proxy between your device and Betly requires credentials before the request can continue.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
