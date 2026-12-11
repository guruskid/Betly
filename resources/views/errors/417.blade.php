@include('errors.partials.page', [
    'code' => 417,
    'title' => 'Expectation failed — Betly',
    'heading' => 'The request expectation could not be met.',
    'message' => 'Betly could not satisfy the request headers sent by the browser. Try again with a current browser.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
