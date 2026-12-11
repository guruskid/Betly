@include('errors.partials.page', [
    'code' => 503,
    'title' => 'Service unavailable — Betly',
    'heading' => 'Betly is temporarily unavailable.',
    'message' => 'We are doing a quick bit of maintenance or an upstream service is restarting. Check back in a few minutes.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
