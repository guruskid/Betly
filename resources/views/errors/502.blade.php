@include('errors.partials.page', [
    'code' => 502,
    'title' => 'Bad gateway — Betly',
    'heading' => 'An upstream service returned an invalid response.',
    'message' => 'A service Betly depends on is having trouble. Please try again in a moment.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Try again',
])
