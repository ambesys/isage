<ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach ($cards as $card)
        <li class="card relative flex min-w-0 gap-3 p-4 hover:border-brand">
            @if ($card['photo'])
                <img src="{{ $card['photo'] }}" alt="" width="48" height="48" loading="lazy" class="size-12 shrink-0 rounded-full border border-line object-cover">
            @else
                <span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-full bg-brand font-serif text-base font-semibold text-white">{{ $card['initials'] }}</span>
            @endif
            <div class="min-w-0 flex-1 break-words text-sm">
                <{{ $heading ?? 'h2' }} class="text-base font-semibold leading-snug"><a href="{{ $card['url'] }}" class="after:absolute after:inset-0 hover:underline">{{ $card['name'] }}</a></{{ $heading ?? 'h2' }}>
                @if ($card['headline'])<p class="line-clamp-2 text-ink-muted">{{ $card['headline'] }}</p>@endif
                @if ($line = implode(' · ', array_filter(isset($organization) ? [$card['position']] : [$card['role'], $card['work']])))<p class="mt-1">{{ $line }}</p>@endif
                @if ($card['confirmed'])<p class="text-xs font-semibold text-ok">{{ $card['confirmed'] }}</p>@endif
                @if ($card['location'])<p class="text-ink-subtle">{{ $card['location'] }}</p>@endif
                @if ($card['subjects'])<p class="mt-2 text-xs text-ink-muted"><span class="sr-only">Subjects: </span>{{ implode(' · ', $card['subjects']) }}</p>@endif
                @if (isset($showOpenTo) && $card['open_to'])<p class="mt-2 text-xs font-semibold text-brand">Open to: {{ Str::lower(implode(', ', $card['open_to'])) }}</p>@endif
            </div>
        </li>
    @endforeach
</ul>
