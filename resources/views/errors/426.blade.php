@include('errors.partials.page', [
    'code' => 426,
    'title' => 'Upgrade required — Betly',
    'heading' => 'This request needs a newer protocol.',
    'message' => 'Update your browser or app, then try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
