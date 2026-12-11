@include('errors.partials.page', [
    'code' => 505,
    'title' => 'HTTP version not supported — Betly',
    'heading' => 'That HTTP version is not supported.',
    'message' => 'Update your browser or app to a current version and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
