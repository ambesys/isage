{{-- One member per row, always in the same order: who, what and where, subjects. --}}
<ul class="space-y-3">
    @foreach ($cards as $card)
        <li class="card relative flex min-w-0 gap-4 p-4 hover:border-brand sm:p-5">
            @if ($card['photo'])
                <img src="{{ $card['photo'] }}" alt="" width="64" height="64" loading="lazy" class="size-12 shrink-0 rounded-full border border-line object-cover sm:size-16">
            @else
                <span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-full bg-brand font-serif text-base font-semibold text-white sm:size-16 sm:text-xl">{{ $card['initials'] }}</span>
            @endif
            <div class="grid min-w-0 flex-1 gap-x-8 gap-y-2 break-words text-sm md:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <div class="min-w-0">
                    <{{ $heading ?? 'h2' }} class="text-lg font-semibold leading-snug"><a href="{{ $card['url'] }}" class="after:absolute after:inset-0 hover:underline">{{ $card['name'] }}</a></{{ $heading ?? 'h2' }}>
                    @if ($card['headline'])<p class="line-clamp-2 text-ink-muted">{{ $card['headline'] }}</p>@endif
                    @if ($card['subjects'])
                        <ul class="mt-2 flex flex-wrap gap-1.5" aria-label="Subjects">
                            @foreach ($card['subjects'] as $slug => $subject)
                                <li>@isset($options['subject'])<a href="{{ $address }}?{{ http_build_query(['subject' => $slug]) }}" rel="nofollow" class="chip-link relative text-xs">{{ $subject }}</a>@else<span class="chip-link text-xs">{{ $subject }}</span>@endisset</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                <div class="min-w-0 space-y-1 md:border-l md:border-line md:pl-5">
                    @if ($line = isset($organization) ? $card['position'] : $card['role'])<p class="font-medium">{{ $line }}</p>@endif
                    @if ($card['work'] && ! isset($organization))<p class="flex gap-1.5"><x-icon name="building-bank" class="mt-0.5 size-4! shrink-0 text-ink-subtle" /><span class="min-w-0">@if ($card['work_url'])<a href="{{ $card['work_url'] }}" class="relative text-brand underline">{{ $card['work'] }}</a>@else{{ $card['work'] }}@endif</span></p>@endif
                    @if ($card['confirmed'])<p><span class="mark-ok"><x-icon name="check" class="size-3.5! shrink-0" />{{ $card['confirmed'] }}</span></p>@endif
                    @if ($card['location'])<p class="text-ink-muted">{{ $card['location'] }}</p>@endif
                    @if (isset($showOpenTo) && $card['open_to'])<p class="text-xs font-semibold text-brand">Open to: {{ Str::lower(implode(', ', $card['open_to'])) }}</p>@endif
                </div>
            </div>
        </li>
    @endforeach
</ul>
