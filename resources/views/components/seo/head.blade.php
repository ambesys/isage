@props(['title' => null, 'description' => null, 'canonical' => null, 'robots' => null, 'image' => null, 'type' => null, 'jsonLd' => []])
@php
    $brandName = brand('name');
    $fullTitle = $title
        ? str_replace(['%page%', '%brand%'], [$title, $brandName], (string) settings('seo.title_template'))
        : $brandName.' — '.brand('tagline');
    $metaDescription = $description ?? brand('description');
    $indexable = app()->isProduction() && settings('seo.allow_indexing');
    $robotsValue = $robots ?? ($indexable ? 'index,follow' : 'noindex,nofollow');
@endphp
<title>{{ $fullTitle }}</title>
<meta name="description" content="{{ $metaDescription }}">
<link rel="canonical" href="{{ $canonical ?? url()->current() }}">
<meta name="robots" content="{{ $robotsValue }}">
<meta property="og:site_name" content="{{ $brandName }}">
<meta property="og:title" content="{{ $fullTitle }}">
<meta property="og:description" content="{{ $metaDescription }}">
<meta property="og:url" content="{{ $canonical ?? url()->current() }}">
<meta property="og:type" content="{{ $type ?? 'website' }}">
@if ($image)
    <meta property="og:image" content="{{ $image }}">
    <meta name="twitter:card" content="summary">
@elseif ($og = settings()->assetUrl('og_default'))
    <meta property="og:image" content="{{ $og }}">
    <meta name="twitter:card" content="summary_large_image">
@endif
{{-- Not on pages that search engines must leave out. --}}
@if ($jsonLd && ! str_contains((string) $robots, 'noindex'))
    <script type="application/ld+json">{!! \Modules\Shared\Support\JsonLd::encode($jsonLd) !!}</script>
@endif
