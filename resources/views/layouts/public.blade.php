<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-seo.head :title="$title ?? null" :description="$description ?? null" :canonical="$canonical ?? null" :robots="$robots ?? null" :image="$seoImage ?? null" :type="$seoType ?? null" :json-ld="$jsonLd ?? []" />
    @vite(['resources/css/app.css', 'resources/js/public.js'])
    <x-layout.brand-style />
    <x-layout.analytics part="head" />
</head>
<body class="flex min-h-screen flex-col pb-[calc(3.75rem+env(safe-area-inset-bottom))] lg:pb-0 print:pb-0">
    <x-layout.analytics part="body" />
    <x-layout.header />
    <x-layout.announcement />
    <main id="main" @class(['flex-1', 'bg-paper-alt' => $tinted ?? false])>
        @yield('content')
    </main>
    <x-layout.footer />
    <x-layout.tab-bar />
    <x-feedback />
    <x-layout.cookie-banner />
</body>
</html>
