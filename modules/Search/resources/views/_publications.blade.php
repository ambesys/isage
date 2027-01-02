<ul class="grid gap-4 {{ $columns ?? 'grid-cols-1' }}">
    @foreach ($cards as $card)
        <li class="card relative min-w-0 break-words p-5 text-sm hover:border-brand">
            <p class="eyebrow">{{ $card['about'] }}</p>
            <h3 class="mt-1 text-lg font-semibold leading-snug"><a href="{{ $card['url'] }}" class="after:absolute after:inset-0 hover:underline">{{ $card['title'] }}</a></h3>
            @if ($card['retracted'])<p class="mt-1 font-semibold text-bad">Retracted</p>@endif
            @if ($card['authors'])<p class="mt-2 text-ink-muted">{{ $card['authors'] }}</p>@endif
            @if ($card['members'])
                <p class="mt-1">On {{ brand('name') }}: @foreach ($card['members'] as $url => $name)<a href="{{ $url }}" class="relative text-brand underline">{{ $name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>
            @endif
            @if ($card['place'])<p class="mt-1">{{ $card['place'] }}</p>@endif
            <p class="mt-2 text-xs text-ink-subtle">{{ implode(' · ', array_filter([$card['doi'] ? 'DOI '.$card['doi'] : null, $card['licence'], $card['typed'] ? 'Details typed by a member' : null])) }}</p>
        </li>
    @endforeach
</ul>
