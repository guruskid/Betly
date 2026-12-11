@include('errors.partials.page', [
    'code' => 412,
    'title' => 'Precondition failed — Betly',
    'heading' => 'A required condition was not met.',
    'message' => 'Refresh the page to load the latest version, then try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Refresh',
])
