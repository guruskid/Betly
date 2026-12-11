@include('errors.partials.page', [
    'code' => 428,
    'title' => 'Precondition required — Betly',
    'heading' => 'Refresh before trying again.',
    'message' => 'Betly needs the latest version of this page before it can apply your change.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Refresh',
])
