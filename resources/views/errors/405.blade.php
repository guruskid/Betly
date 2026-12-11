@include('errors.partials.page', [
    'code' => 405,
    'title' => 'Method not allowed — Betly',
    'heading' => 'That action is not supported here.',
    'message' => 'The page was opened with a request type Betly does not support. Go back and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
    'secondaryUrl' => url('/predictions'),
    'secondaryLabel' => 'Browse predictions',
])
