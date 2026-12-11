@include('errors.partials.page', [
    'code' => 501,
    'title' => 'Not implemented — Betly',
    'heading' => 'This feature is not available yet.',
    'message' => 'The action exists in a newer version of Betly but is not enabled on this server.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
