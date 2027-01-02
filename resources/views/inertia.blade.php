<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ brand('name') }}</title>
    @vite(['resources/js/app.js'])
    <x-layout.brand-style />
    @inertiaHead
</head>
<body class="min-h-screen bg-paper-alt">
    @inertia
    <x-feedback />
</body>
</html>
