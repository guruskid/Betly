@include('errors.partials.page', [
    'code' => 402,
    'title' => 'Payment required — Betly',
    'heading' => 'This area needs an active plan.',
    'message' => 'Choose a plan to unlock this part of Betly, or sign in with an account that already has access.',
    'actionUrl' => url('/pricing'),
    'actionLabel' => 'View plans',
    'secondaryUrl' => url('/'),
    'secondaryLabel' => 'Back home',
])
