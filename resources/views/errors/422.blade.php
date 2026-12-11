@include('errors.partials.page', [
    'code' => 422,
    'title' => 'Unprocessable content — Betly',
    'heading' => 'Some of the details need correcting.',
    'message' => 'Check the form fields and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
