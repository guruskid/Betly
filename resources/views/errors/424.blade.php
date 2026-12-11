@include('errors.partials.page', [
    'code' => 424,
    'title' => 'Failed dependency — Betly',
    'heading' => 'A related request failed.',
    'message' => 'This action could not finish because a service it depends on was unavailable. Try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
