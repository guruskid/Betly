@include('errors.partials.page', [
    'code' => 406,
    'title' => 'Not acceptable — Betly',
    'heading' => 'This page cannot be shown in that format.',
    'message' => 'Your browser requested a response format Betly does not provide for this page.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Return home',
])
