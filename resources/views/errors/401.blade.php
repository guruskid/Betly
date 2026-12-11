@include('errors.partials.page', [
    'code' => 401,
    'title' => 'Sign in required — Betly',
    'heading' => 'Please sign in to continue.',
    'message' => 'Your session may have expired, or this page is only available to signed-in members.',
    'actionUrl' => url('/login'),
    'actionLabel' => 'Sign in',
    'secondaryUrl' => url('/'),
    'secondaryLabel' => 'Back home',
])
