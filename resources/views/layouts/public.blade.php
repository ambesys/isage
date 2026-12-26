<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-seo.head :title="$title ?? null" :description="$description ?? null" :canonical="$canonical ?? null" :robots="$robots ?? null" :image="$seoImage ?? null" :type="$seoType ?? null" :json-ld="$jsonLd ?? []" />
    @vite(['resources/css/app.css', 'resources/js/public.js'])
    <x-layout.brand-style />
</head>
<body class="flex min-h-screen flex-col">
    <x-layout.header />
    <main id="main" @class(['flex-1', 'bg-paper-alt' => $tinted ?? false])>
        @yield('content')
    </main>
    <x-layout.footer />
</body>
</html>
