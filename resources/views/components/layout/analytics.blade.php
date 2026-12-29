@props(['part'])
{{-- Only where Analytics allows it. SecurityHeaders lets Google's addresses through only on pages where this ran. --}}
@php($analytics = app(\Modules\Platform\Services\Analytics::class))
@if ($analytics->loads(request()))
    @if ($part === 'head')
        {{ request()->attributes->set(\Modules\Platform\Services\Analytics::LOADED, true) }}
        <meta name="gtm-container" content="{{ $analytics->container() }}">
        @vite('resources/js/analytics.js')
    @else
        <noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ $analytics->container() }}" height="0" width="0" title="Google Tag Manager" class="hidden"></iframe></noscript>
    @endif
@endif
