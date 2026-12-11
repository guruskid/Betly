@include('errors.partials.page', [
    'code' => 400,
    'title' => 'Bad request — Betly',
    'heading' => 'That request could not be understood.',
    'message' => 'Check the link or form and try again. If you followed a link from another site, it may be malformed.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Return home',
    'secondaryUrl' => url('/predictions'),
    'secondaryLabel' => 'Browse predictions',
])
