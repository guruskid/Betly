@include('errors.partials.page', [
    'code' => 415,
    'title' => 'Unsupported media type — Betly',
    'heading' => 'That file type is not supported.',
    'message' => 'Upload a supported image or document format and try again.',
    'actionUrl' => url('/'),
    'actionLabel' => 'Back home',
])
