@include('errors.partials.page', [
    'code' => 414,
    'title' => 'URI too long — Betly',
    'heading' => 'That link is too long.',
    'message' => 'The address contains more data than Betly can process. Shorten the link and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
