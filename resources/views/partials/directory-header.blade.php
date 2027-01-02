{{-- The top of a search page: what it lists, and one large search box. The filters on the left belong to the same form. --}}
<header class="card flex items-center justify-between gap-10 p-5 sm:p-7">
    <div class="min-w-0 flex-1">
        @isset($organization)<p class="mb-2 text-sm"><a href="{{ route('organizations.show', $organization->slug) }}" class="text-brand underline">Back to {{ $organization->official_name }}</a></p>@endisset
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <h1 class="text-2xl font-semibold sm:text-3xl">{{ $title }}</h1>
            @if ($counted ?? true)<x-count :number="$results->total()" :noun="$noun" :found="$chosen !== []" :listed="$noun === 'member'" />@endif
        </div>
        <p class="mt-2 max-w-reading text-ink-muted">{{ $intro }}</p>
        <form id="d-form" action="{{ $address }}" method="get" role="search" aria-label="{{ $title }}" class="mt-5 flex max-w-3xl gap-2">
            <label for="d-q" class="sr-only">{{ $textLabel ?? 'Name or keyword' }}</label>
            <input id="d-q" name="q" type="search" maxlength="200" value="{{ $chosen['q'] ?? '' }}" placeholder="{{ $textLabel ?? 'Name or keyword' }}" class="block min-w-0 flex-1 rounded-md border border-ink-subtle bg-paper px-4 py-2.5">
            <button type="submit" class="btn-primary shrink-0"><x-icon name="search" class="size-4!" />Search</button>
        </form>
        @php($key = collect(['subject', 'type'])->first(fn ($k) => count($options[$k]['values'] ?? []) > 1))
        @if ($key && ! $chosen)
            <ul class="mt-4 flex flex-wrap gap-2 text-sm" aria-label="{{ $options[$key]['label'] }}">
                @foreach (array_slice($options[$key]['values'], 0, 5, true) as $value => $label)
                    <li @class(["max-sm:hidden" => $loop->index > 2])><a href="{{ $address }}?{{ http_build_query([$key => $value]) }}" rel="nofollow" class="chip-link">{{ preg_replace('/ \([\d,]+\)$/', '', $label) }}</a></li>
                @endforeach
            </ul>
        @endif
        @if ($link ?? null)<p class="mt-4"><a href="{{ $link[0] }}" class="btn-secondary">{{ $link[1] }}</a></p>@endif
    </div>
    <x-art.picture :name="$art" class="hidden h-auto w-52 shrink-0 lg:block" />
</header>
