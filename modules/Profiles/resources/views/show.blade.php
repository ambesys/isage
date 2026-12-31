@extends('layouts.public', [
    'title' => $seo['title'] ?? $name,
    'description' => $seo['description'] ?? null,
    'seoImage' => $seo['image'] ?? null,
    'seoType' => 'profile',
    'jsonLd' => $seo['jsonLd'] ?? [],
    'canonical' => route('profiles.show', $profile->username),
    'robots' => $robots ?? null,
    'tinted' => true,
])

@section('content')
    @isset($previewAs)
        <div class="border-b border-warn bg-paper">
            <div class="container-page flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
                <p><strong>Preview:</strong> this is how your profile looks to
                    {{ ['public' => 'visitors who are not signed in', 'member' => 'signed-in members', 'connection' => 'your connections'][$previewAs] }}.</p>
                <nav class="flex gap-2">
                    @foreach (['public' => 'Visitors', 'member' => 'Members', 'connection' => 'Connections'] as $as => $label)
                        <a href="{{ route('app.profile.preview', ['as' => $as]) }}" class="rounded px-2 py-1 {{ $previewAs === $as ? 'bg-brand text-white' : 'underline' }}">{{ $label }}</a>
                    @endforeach
                    <a href="{{ route('app.profile.edit') }}" class="btn-secondary py-1">Back to editing</a>
                </nav>
            </div>
        </div>
    @endisset

    @if (! empty($profileHidden))
        <div class="container-page py-16">
            <div class="card text-center">
                <h1 class="text-2xl font-semibold">This audience cannot see your profile</h1>
                <p class="mt-2 text-ink-muted">@if ($profile->hidden_at)Our staff hid your profile. <a href="{{ route('app.decisions') }}" class="text-brand underline">See why</a>.@else Your profile visibility is set to <strong>{{ $profile->visibility->label() }}</strong>.@endif These viewers would see a "page not found" message.</p>
            </div>
        </div>
    @else
    <div class="container-page space-y-5 py-6">
        @if ($viewer->isOwner && $profile->hidden_at)
            <p class="rounded-md border-l-4 border-bad bg-paper px-4 py-3 text-sm text-bad">Our staff hid your profile. Only you can see it. <a href="{{ route('app.decisions') }}" class="underline">See why, and how to appeal</a></p>
        @endif
        @php
            $all = collect($sections)->keyBy('key');
            $checks = $all->pluck('items')->filter()->collapse()->filter(fn ($i) => ! empty($i['badges']));
            $facts = array_filter(['map-pin' => $location ?: null, 'calendar' => 'Member since '.$member_since]);
            $tags = $all->only(['subjects', 'interests']);
            $main = $all->except(['about', 'bio', 'roles', 'subjects', 'interests', 'links', 'contact']);
            $about = $all->only(['about', 'bio']);
            // Short lists stand side by side, so that a new profile does not look empty.
            $short = $main->filter(fn ($s) => isset($s['items']) && count($s['items']) <= 2)->keys();
            $wide = $short->count() % 2 ? $short->last() : null;
            $side = ! empty($mine) || ! empty($related) || $checks->isNotEmpty() || $citations;
        @endphp
        <div @class(['grid items-start gap-5 lg:grid-cols-[18rem_minmax(0,1fr)]', 'xl:grid-cols-[18rem_minmax(0,1fr)_18rem]' => $side])>
        {{-- Left: who this is --}}
        <div @class(['min-w-0 space-y-5', 'lg:row-span-2 xl:row-span-1' => $side])>
            <header class="card overflow-hidden p-0 text-center">
                <div data-animate aria-hidden="true" class="relative h-24 overflow-hidden bg-brand">
                    {{-- Our own drawing: the fine lines of the certificate seal --}}
                    <svg viewBox="-200 -200 400 400" class="absolute top-1/2 left-1/2 size-80 -translate-1/2 text-accent" fill="none" stroke="currentColor" stroke-width="1" focusable="false">
                        @for ($i = 0; $i < 12; $i++)<ellipse class="draw" pathLength="1" rx="190" ry="70" transform="rotate({{ $i * 15 }})" opacity="0.55" />@endfor
                    </svg>
                </div>
                <div class="px-5 pb-5 break-words">
                    @if ($photo_url)
                        <img src="{{ $photo_url }}" alt="Photo of {{ $name }}" width="128" height="128" class="relative mx-auto -mt-16 size-32 rounded-full border border-line bg-paper object-cover ring-4 ring-paper">
                    @else
                        <span aria-hidden="true" class="relative mx-auto -mt-16 flex size-32 items-center justify-center rounded-full bg-secondary font-serif text-4xl font-semibold text-white ring-4 ring-paper">{{ mb_strtoupper(mb_substr($profile->given_name, 0, 1).mb_substr((string) $profile->family_name, 0, 1)) }}</span>
                    @endif
                    <h1 class="mt-3 text-2xl font-semibold leading-tight">{{ $name }}</h1>
                    @if ($profile->user->name_latin && $profile->user->name_latin !== $name)<p class="text-ink-muted">{{ $profile->user->name_latin }}</p>@endif
                    @if ($headline)<p class="mt-1 text-ink-muted">{{ $headline }}</p>@endif
                    @if ($primary_role)<p class="mt-3"><span class="inline-block rounded-full bg-sage-tint px-3 py-1 text-sm font-semibold text-brand">{{ $primary_role }}</span></p>@endif
                    <ul class="mt-3 space-y-1.5 text-sm text-ink-muted">
                        @foreach ($facts as $icon => $fact)<li class="flex items-center justify-center gap-1.5"><x-icon :name="$icon" class="size-4! shrink-0 text-secondary" />{{ $fact }}</li>@endforeach
                        <li class="flex items-center justify-center gap-1.5">@if ($checks->isNotEmpty())<x-icon name="circle-check" class="size-4! shrink-0 text-ok" />@endif{{ $verification_summary }}</li>
                    </ul>
                    @if ($viewer->isOwner)
                        <a href="{{ route('app.profile.edit') }}" class="btn-primary mt-4 w-full">Edit profile</a>
                    @elseif (isset($follow))
                        <div class="mt-4 flex flex-wrap justify-center gap-3">
                            <x-follow-button :follow="$follow" />
                            <x-connect-link :connect="$connect" />
                        </div>
                    @endif
                </div>
                @if ($all->has('roles') && count($all['roles']['list'] ?? []) > 1)
                    <div class="border-t border-line px-5 py-4 text-left">
                        <h2 id="s-roles" class="eyebrow scroll-mt-24">{{ $all['roles']['label'] }}</h2>
                        <p class="mt-1.5 text-sm">{{ implode(' · ', $all['roles']['list']) }}</p>
                    </div>
                @endif
            </header>
            @foreach ($all->only(['links', 'contact']) as $section)
                <section class="card p-5" aria-labelledby="s-{{ $section['key'] }}">
                    <h2 id="s-{{ $section['key'] }}" class="eyebrow flex scroll-mt-24 items-center gap-2"><x-icon :name="$section['icon']" class="size-4! text-secondary" />{{ $section['label'] }}</h2>
                    @if (isset($section['items']))
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach ($section['items'] as $item)
                                <li class="relative -mx-2 flex items-center gap-3 rounded-md p-2 transition-colors @if (! empty($item['url'])) hover:bg-paper-alt @endif">
                                    @if (empty($item['orcid']))<x-icon-tile :name="$item['icon']['name']" :letters="$item['icon']['letters']" />@endif
                                    <div class="min-w-0 flex-1 break-words">
                                        @if (! empty($item['orcid']))
                                            <x-orcid-id :value="$item['orcid']['value']" :authenticated="$item['orcid']['authenticated']" />
                                        @elseif (! empty($item['url']))
                                            <a href="{{ $item['url'] }}" rel="nofollow ugc noopener" target="_blank" class="font-semibold text-brand after:absolute after:inset-0 hover:underline">{{ $item['title'] }}</a>
                                            <span class="block text-xs text-ink-subtle">{{ Str::after((string) parse_url($item['url'], PHP_URL_HOST), 'www.') }}@if ($item['meta']) · {{ $item['meta'] }}@endif</span>
                                        @else
                                            <span class="block text-xs text-ink-subtle">{{ $item['subtitle'] }}</span>{{ $item['title'] }}
                                        @endif
                                    </div>
                                    @if (! empty($item['url']) && empty($item['orcid']))<x-icon name="external-link" class="size-4! shrink-0 text-ink-subtle" />@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
        </div>

        {{-- Middle: what the member wrote --}}
        <div class="grid min-w-0 grid-flow-dense gap-5 md:grid-cols-2">
            @if ($main->count() > 3)
                <nav aria-label="Sections of this profile" class="card tab-row flex gap-1 overflow-x-auto p-2 md:col-span-2">
                    @foreach ($main as $section)
                        <a href="#s-{{ $section['key'] }}" class="flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1.5 text-sm text-ink-muted transition-colors hover:bg-sage-tint hover:text-brand"><x-icon :name="$section['icon']" class="size-4! text-secondary" />{{ $section['label'] }}</a>
                    @endforeach
                </nav>
            @endif
            @foreach ($about as $section)
                <section class="card p-5 md:col-span-2" aria-labelledby="s-{{ $section['key'] }}">
                    <h2 id="s-{{ $section['key'] }}" class="scroll-mt-24 text-lg font-semibold">{{ $section['label'] }}</h2>
                    <p class="mt-2 max-w-reading whitespace-pre-line text-ink-muted">{{ $section['text'] ?? '' }}</p>
                </section>
            @endforeach
            @if ($tags->isNotEmpty())
                <div class="card space-y-4 p-5 md:col-span-2">
                    @foreach ($tags as $section)
                        <section aria-labelledby="s-{{ $section['key'] }}">
                            <h2 id="s-{{ $section['key'] }}" class="scroll-mt-24 text-lg font-semibold">{{ $section['label'] }}</h2>
                            <ul class="mt-2 flex flex-wrap gap-2">@foreach ($section['tags'] ?? [] as $tag)<li class="rounded-full bg-sage-tint px-3 py-1 text-sm">{{ $tag }}</li>@endforeach</ul>
                        </section>
                    @endforeach
                </div>
            @endif
            @foreach ($main as $section)
                @php($timeline = in_array($section['key'], ['affiliations', 'experience', 'qualifications'], true))
                <section data-animate @class(['card min-w-0 self-stretch p-5', 'md:col-span-2' => ! $short->contains($section['key']) || $wide === $section['key']]) aria-labelledby="s-{{ $section['key'] }}">
                    <div class="flex items-center gap-3"><x-icon-tile :name="$section['icon']" /><h2 id="s-{{ $section['key'] }}" class="scroll-mt-24 text-lg font-semibold">{{ $section['label'] }}</h2></div>
                    @if (isset($section['text']))
                        <p class="mt-4 max-w-reading whitespace-pre-line text-ink-muted">{{ $section['text'] }}</p>
                    @endif
                    @if (isset($section['items']))
                        <ul @class(['mt-1 divide-y divide-line' => ! $timeline, 'mt-4 space-y-5' => $timeline])>
                            @foreach ($section['items'] as $item)
                                <li @class(['py-4 last:pb-0' => ! $timeline, 'relative pl-12' => $timeline])>
                                    @if ($timeline)
                                        <span aria-hidden="true" class="pop absolute top-1.5 left-3 size-3 rounded-full border-2 border-accent bg-paper"></span>
                                        @unless ($loop->last)<span aria-hidden="true" class="grow-down absolute top-6 -bottom-6 left-[1.0625rem] w-px bg-line"></span>@endunless
                                    @endif
                                    <div class="min-w-0 break-words">
                                        <p class="relative font-semibold">@if (! empty($item['page_url']))<a href="{{ $item['page_url'] }}" class="hover:underline">{{ $item['title'] }}</a>@elseif (! empty($item['url']))<a href="{{ $item['url'] }}" rel="nofollow ugc noopener" class="hover:underline">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif @if (! empty($item['badges']))<x-checked :badges="$item['badges']" />@endif</p>
                                        @if (! empty($item['warning']))<p class="text-sm font-semibold text-bad">{{ $item['warning'] }}</p>@endif
                                        @if (! empty($item['linked_org']))
                                            <p class="text-sm text-ink-muted"><a href="{{ route('organizations.show', $item['linked_org']['slug']) }}" class="text-brand underline">{{ $item['subtitle'] }}</a></p>
                                        @elseif ($item['subtitle'])
                                            <p class="text-sm text-ink-muted">{{ $item['subtitle'] }}</p>
                                        @endif
                                        @if ($item['meta'])<p class="mt-1 flex items-center gap-1.5 text-xs text-ink-subtle">@if ($timeline)<x-icon name="calendar" class="size-3.5! shrink-0" />@endif<span>{{ $item['meta'] }}</span></p>@endif
                                        @if (! empty($item['body']))<p class="mt-2 max-w-reading text-sm text-ink-muted">{{ $item['body'] }}</p>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if (! empty($section['note']))<p class="mt-3 text-sm text-ink-muted">{{ $section['note'] }}</p>@endif
                    @endif
                </section>
            @endforeach
            @if ($main->isEmpty() && $about->isEmpty() && $tags->isEmpty())
                <p class="card text-ink-muted md:col-span-2">This member has not added public profile details yet.</p>
            @endif
            <p class="px-1 text-sm text-ink-subtle md:col-span-2">{{ $checks->isEmpty() ? 'No item on this page has been checked yet. ' : 'We checked the items with a check mark. ' }}The member added {{ $checks->isEmpty() ? 'the details' : 'everything else' }}. <a href="{{ url('/verification-policy') }}" class="underline">How we verify</a></p>
        </div>

        {{-- Right: around the profile --}}
        <aside @class(['min-w-0 space-y-5', 'lg:col-start-2 xl:col-start-3' => $side])>
            @if (! empty($mine))
                <section class="card p-5 text-sm">
                    <h2 class="eyebrow">Only you see this</h2>
                    <p class="mt-3"><strong>{{ number_format($mine['views']['total']) }}</strong> profile {{ Str::plural('view', $mine['views']['total']) }} in the last {{ $mine['views']['days'] }} days</p>
                    <p class="mt-1">Profile {{ $mine['score'] }}% complete</p>
                    @if ($mine['missing'])<ul class="mt-3 space-y-1.5">@foreach ($mine['missing'] as $item)<li><a href="{{ $item['href'] }}" class="text-brand underline">{{ $item['label'] }}</a></li>@endforeach</ul>@endif
                </section>
            @endif
            @if ($checks->isNotEmpty())
                <section class="card p-5">
                    <h2 class="eyebrow">What has been checked</h2>
                    @foreach ($checks as $item)
                        <p class="mt-3 text-sm font-semibold break-words">{{ $item['title'] }}</p>
                        @foreach ($item['badges'] as $badge)<p class="text-sm text-ink-muted">{{ $badge }}</p>@endforeach
                    @endforeach
                </section>
            @endif
            @if ($citations)
                <section class="card p-5 text-sm">
                    <h2 class="eyebrow">Citations</h2>
                    <p class="mt-3"><strong class="text-lg">{{ number_format($citations['citations']) }}</strong> for {{ $citations['works'] }} {{ Str::plural('publication', $citations['works']) }} with confirmed authorship</p>
                    <p class="mt-2 text-xs text-ink-subtle">Counted by <a href="https://openalex.org" rel="noopener" class="underline">{{ $citations['source'] }}</a>, {{ $citations['as_of']->toFormattedDateString() }}. Habits differ between fields, so this does not measure quality.</p>
                </section>
            @endif
            @if (! empty($related))
                <section class="card p-5" aria-labelledby="related">
                    <h2 id="related" class="eyebrow">Similar members</h2>
                    <ul class="mt-1 divide-y divide-line text-sm">
                        @foreach ($related as $person)
                            <li class="flex gap-3 py-3 last:pb-0">
                                @if ($person['photo'])
                                    <img src="{{ $person['photo'] }}" alt="" width="40" height="40" loading="lazy" class="size-10 shrink-0 rounded-full border border-line object-cover">
                                @else
                                    <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand font-serif text-sm font-semibold text-white">{{ $person['initials'] }}</span>
                                @endif
                                <div class="min-w-0 break-words">
                                    <a href="{{ $person['url'] }}" class="font-semibold text-brand underline">{{ $person['name'] }}</a>
                                    @if ($person['headline'])<p class="line-clamp-2 text-ink-muted">{{ $person['headline'] }}</p>@endif
                                    <p class="text-xs text-ink-subtle">{{ $person['reason'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($viewer->isMember && ! $viewer->isOwner && ! $viewer->previewAs)
                <p class="flex flex-wrap gap-x-5 gap-y-1 px-2 text-sm"><a href="{{ route('app.report', $profile->username) }}" class="text-ink-muted underline">Report this member</a><a href="{{ route('app.network.block', $profile->username) }}" class="text-ink-muted underline">Block this member</a></p>
            @endif
        </aside>
        </div>
    </div>
    @endif
@endsection
