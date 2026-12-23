@php
    $canonicalUrl = $canonicalUrl ?? url()->current();
    $robots = $robots ?? 'index, follow';
    $metaTitle = $metaTitle ?? trim($__env->yieldContent('title')) ?: config('app.name');
    $metaDescription = $metaDescription ?? trim($__env->yieldContent('description'));
    $socialImage = $socialImage ?? asset('assets/og-betly.png');
    $metaType = $metaType ?? 'website';
    $structuredSchemas = [];

    if (! empty($structuredData)) {
        $isList = array_is_list($structuredData);

        if ($isList && is_array($structuredData[0] ?? null)) {
            $structuredSchemas = $structuredData;
        } else {
            $structuredSchemas = [$structuredData];
        }
    }
@endphp

@push('head')
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:site_name" content="Betly">
    <meta property="og:locale" content="en_NG">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:type" content="{{ $metaType }}">
    <meta property="og:image" content="{{ $socialImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $socialImage }}">
    @foreach ($structuredSchemas as $schema)
        <script type="application/ld+json">{!! json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endforeach
@endpush
