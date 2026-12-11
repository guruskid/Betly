@include('errors.partials.page', [
    'code' => 425,
    'title' => 'Too early — Betly',
    'heading' => 'That request arrived too early.',
    'message' => 'Wait a moment, refresh the page and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Refresh',
])
