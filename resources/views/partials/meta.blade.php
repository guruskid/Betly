@php
    $canonicalUrl = $canonicalUrl ?? url()->current();
    $robots = $robots ?? 'index, follow';
    $metaTitle = $metaTitle ?? trim($__env->yieldContent('title')) ?: config('app.name');
    $metaDescription = $metaDescription ?? trim($__env->yieldContent('description'));
    $socialImage = $socialImage ?? asset('assets/og-betly.png');
    $metaType = $metaType ?? 'website';
@endphp

@push('head')
    <meta name="robots" content="{{ $robots }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:type" content="{{ $metaType }}">
    <meta property="og:image" content="{{ $socialImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $socialImage }}">
    @if (! empty($structuredData))
        <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @endif
@endpush
