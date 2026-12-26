@props(['trail'])
{{-- Name => address. The last one is this page. --}}
<nav aria-label="Breadcrumb" class="break-words text-sm text-ink-subtle">
    @foreach ($trail as $name => $url)@if ($loop->last)<span aria-current="page">{{ $name }}</span>@else<a href="{{ $url }}" class="underline">{{ $name }}</a> / @endif
    @endforeach
</nav>
