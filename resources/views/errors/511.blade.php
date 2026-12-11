@include('errors.partials.page', [
    'code' => 511,
    'title' => 'Network authentication required — Betly',
    'heading' => 'Your network needs authentication.',
    'message' => 'Sign in to the network or Wi-Fi portal, then return to Betly.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
