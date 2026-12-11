@include('errors.partials.page', [
    'code' => 410,
    'title' => 'Gone — Betly',
    'heading' => 'This page has been permanently removed.',
    'message' => 'The content you requested is no longer available and will not come back.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
    'secondaryUrl' => url('/predictions'),
    'secondaryLabel' => 'Browse predictions',
])
