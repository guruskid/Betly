@include('errors.partials.page', [
    'code' => 404,
    'title' => 'Page not found — Betly',
    'heading' => 'That page has gone off target.',
    'message' => 'The link may be outdated, or the fixture or prediction may have been removed.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
    'secondaryUrl' => url('/predictions'),
    'secondaryLabel' => 'Browse predictions',
])
