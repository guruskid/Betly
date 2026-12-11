@include('errors.partials.page', [
    'code' => 418,
    'title' => 'I\'m a teapot — Betly',
    'heading' => 'This server is a teapot.',
    'message' => 'Short and stout. There is no coffee here, but the predictions are still on the desk.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
    'secondaryUrl' => url('/predictions'),
    'secondaryLabel' => 'Browse predictions',
])
