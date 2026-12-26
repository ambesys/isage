@if ($results->hasPages() && $results->isNotEmpty())
    <nav aria-label="Pages" class="flex items-center justify-center gap-4 text-sm">
        @if ($results->previousPageUrl())<a href="{{ $results->previousPageUrl() }}" rel="prev" class="btn-secondary">Previous</a>@endif
        <span>Page {{ $results->currentPage() }} of {{ number_format($results->lastPage()) }}</span>
        @if ($results->hasMorePages())<a href="{{ $results->nextPageUrl() }}" rel="next" class="btn-secondary">Next</a>@endif
    </nav>
@endif
