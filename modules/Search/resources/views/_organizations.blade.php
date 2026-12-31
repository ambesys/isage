<ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
    @foreach ($cards as $card)
        <li class="card relative flex min-w-0 gap-3 p-4 hover:border-brand">
            @if ($card['logo'])
                <img src="{{ $card['logo'] }}" alt="" width="44" height="44" loading="lazy" class="size-11 shrink-0 rounded-md border border-line bg-paper object-contain p-1">
            @else
                <span aria-hidden="true" class="flex size-11 shrink-0 items-center justify-center rounded-md border border-line bg-paper-alt font-serif text-lg font-semibold text-brand">{{ $card['initial'] }}</span>
            @endif
            <div class="min-w-0 flex-1 break-words text-sm">
                <{{ $heading ?? 'h2' }} class="text-base font-semibold leading-snug"><a href="{{ $card['url'] }}" class="after:absolute after:inset-0 hover:underline">{{ $card['name'] }}</a></{{ $heading ?? 'h2' }}>
                <p class="mt-0.5 text-ink-muted">{{ implode(' · ', array_filter([$card['type'], $card['location']])) }}</p>
                @if ($card['issn'])<p class="text-ink-subtle">ISSN {{ $card['issn'] }}</p>@endif
                @if ($card['verified'])<p class="mt-2 text-xs font-semibold text-ok">Verified organization</p>@elseif (! $card['claimed'])<p class="mt-2 text-xs text-ink-subtle">Unclaimed page · information from ROR</p>@endif
            </div>
        </li>
    @endforeach
</ul>
