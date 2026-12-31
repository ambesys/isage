{{-- Used when the site itself is failing: no database, settings, session or built assets. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
@php($brandName = offline_brand_name())
<title>{{ $title }}{{ $brandName !== '' ? ' · '.$brandName : '' }}</title>
<style>
:root{--color-brand:#18284a;--color-accent:#b8954a;--color-paper:#fff;--color-paper-alt:#eaefeb;--color-ok:#4f6f5b;--color-line:#d3dbd5;--color-ink-muted:#4a5360;--color-ink-subtle:#616975}
body{margin:0;min-height:100vh;display:grid;place-items:center;font:16px/1.5 system-ui,sans-serif;color:#1b1f24;background:#fff}
main{max-width:34rem;padding:2rem;text-align:center}svg{height:9rem}h1{color:#18284a;font:600 1.9rem/1.2 Georgia,serif;margin:1.5rem 0 .75rem}p{color:#4a5360;margin:0 0 1.5rem}
.brand{font:600 1.25rem/1.2 Georgia,serif;color:#18284a}a{display:inline-block;background:#18284a;color:#fff;padding:.75rem 1.5rem;border-radius:.375rem;font-weight:600;text-decoration:none}
</style>
</head>
<body><main>@if ($brandName !== '')<p class="brand">{{ $brandName }}</p>@endif<x-art.scene :name="$scene" /><h1>{{ $title }}</h1><p>{{ $message }}</p><a href="/">Try the home page</a></main></body>
</html>
