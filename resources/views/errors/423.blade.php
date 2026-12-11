@include('errors.partials.page', [
    'code' => 423,
    'title' => 'Locked — Betly',
    'heading' => 'This resource is locked.',
    'message' => 'The item is temporarily unavailable. Try again later or contact support.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
