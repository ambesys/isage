@if ($results->isEmpty() && ! ($elsewhere ?? false))
    <div class="card py-10 text-center">
        <h2 class="text-xl font-semibold">{{ $chosen ? $nobody : ($start ?? 'Nothing is listed here yet') }}</h2>
        <p class="mt-2 text-ink-muted">
            @if ($results->currentPage() > 1)
                This page is empty. <a href="{{ $results->url(1) }}" class="text-brand underline">Go to the first page</a>.
            @elseif ($chosen)
                Check the spelling, or use fewer filters.
            @else
                {{ $empty }}
            @endif
        </p>
    </div>
@endif
