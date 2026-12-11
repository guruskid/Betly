@include('errors.partials.page', [
    'code' => 507,
    'title' => 'Insufficient storage — Betly',
    'heading' => 'The server is out of storage.',
    'message' => 'Betly could not save the request because storage is full. Please try again later.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
