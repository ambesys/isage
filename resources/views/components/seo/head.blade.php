@props(['title' => null, 'description' => null, 'canonical' => null, 'robots' => null])
@php
    // Minimal Phase-0 head. Replaced by the Seo module's resolver in Phase 4.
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
<meta property="og:type" content="website">
@if ($og = settings()->assetUrl('og_default'))
    <meta property="og:image" content="{{ $og }}">
    <meta name="twitter:card" content="summary_large_image">
@endif
