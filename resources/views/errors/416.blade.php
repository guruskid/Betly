@include('errors.partials.page', [
    'code' => 416,
    'title' => 'Range not satisfiable — Betly',
    'heading' => 'That range is not available.',
    'message' => 'The requested part of the file or resource is outside the available range.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
