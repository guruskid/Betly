@include('errors.partials.page', [
    'code' => 403,
    'title' => 'Access denied — Betly',
    'heading' => 'This area needs different access.',
    'message' => 'You do not have permission to view this page. If you believe this is a mistake, sign in with the correct account.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
    'secondaryUrl' => url('/predictions'),
    'secondaryLabel' => 'Browse predictions',
])
