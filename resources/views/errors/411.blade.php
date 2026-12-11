@include('errors.partials.page', [
    'code' => 411,
    'title' => 'Length required — Betly',
    'heading' => 'The request needs a valid length.',
    'message' => 'The browser did not include the information Betly needs to process this request.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
