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
    <div class="container-page space-y-6 py-8">
        @if ($viewer->isOwner && $profile->hidden_at)
            <p class="rounded-md border-l-4 border-bad bg-paper px-4 py-3 text-sm text-bad">Our staff hid your profile. Only you can see it. <a href="{{ route('app.decisions') }}" class="underline">See why, and how to appeal</a></p>
        @endif
        <header class="card p-2"><div class="seal-frame flex flex-col gap-6 p-6 sm:flex-row sm:items-center sm:p-8">
            @if ($photo_url)
                <img src="{{ $photo_url }}" alt="Photo of {{ $name }}" width="128" height="128" class="size-28 shrink-0 rounded-full border border-line object-cover">
            @else
                <span aria-hidden="true" class="flex size-28 shrink-0 items-center justify-center rounded-full bg-brand font-serif text-4xl font-semibold text-white">
                    {{ mb_strtoupper(mb_substr($profile->given_name, 0, 1).mb_substr((string) $profile->family_name, 0, 1)) }}
                </span>
            @endif
            <div class="min-w-0 flex-1 break-words">
                <h1 class="text-3xl font-semibold sm:text-4xl">{{ $name }}</h1>
                @if ($profile->user->name_latin && $profile->user->name_latin !== $name)<p class="text-lg text-ink-muted">{{ $profile->user->name_latin }}</p>@endif
                @if ($headline)<p class="mt-2 text-lg text-ink-muted">{{ $headline }}</p>@endif
                <p class="mt-2 text-sm text-ink-subtle">
                    {{ implode(' · ', array_filter([$primary_role, $location ?: null, 'Member since '.$member_since])) }}
                </p>
                <p class="mt-3 text-sm text-ink-muted" title="Each verified item shows exactly what was confirmed. Everything else is self-reported.">
                    {{ $verification_summary }} · other details self-reported
                </p>
            </div>
            @if ($viewer->isOwner)
                <a href="{{ route('app.profile.edit') }}" class="btn-primary self-start sm:self-center">Edit profile</a>
            @elseif (isset($follow))
                <div class="flex shrink-0 flex-wrap gap-3 self-start sm:self-center">
                    <x-follow-button :follow="$follow" />
                    <x-connect-link :connect="$connect" />
                </div>
            @endif
        </div></header>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div class="min-w-0 space-y-6">
            @forelse (collect($sections)->whereNotIn('key', ['roles', 'subjects', 'interests', 'links', 'contact']) as $section)
                <section class="card" aria-labelledby="s-{{ $section['key'] }}">
                    <h2 id="s-{{ $section['key'] }}" class="text-xl font-semibold">{{ $section['label'] }}</h2>
                    @if (isset($section['text']))
                        <p class="mt-3 max-w-reading whitespace-pre-line text-ink-muted">{{ $section['text'] }}</p>
                    @endif
                    @if (isset($section['items']))
                        <ul class="mt-1 divide-y divide-line">
                            @foreach ($section['items'] as $item)
                                <li class="flex flex-col gap-2 py-4 last:pb-0 sm:flex-row sm:items-start sm:justify-between sm:gap-6">
                                    <div class="min-w-0 break-words">
                                        <p class="font-semibold">@if (! empty($item['page_url']))<a href="{{ $item['page_url'] }}" class="hover:underline">{{ $item['title'] }}</a>@elseif (! empty($item['url']))<a href="{{ $item['url'] }}" rel="nofollow ugc noopener" class="hover:underline">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif</p>
                                        @if (! empty($item['warning']))<p class="text-sm font-semibold text-bad">{{ $item['warning'] }}</p>@endif
                                        @if (! empty($item['linked_org']))
                                            <p class="text-sm text-ink-muted"><a href="{{ route('organizations.show', $item['linked_org']['slug']) }}" class="text-brand underline">{{ $item['subtitle'] }}</a></p>
                                        @elseif ($item['subtitle'])
                                            <p class="text-sm text-ink-muted">{{ $item['subtitle'] }}</p>
                                        @endif
                                        @if ($item['meta'])<p class="text-xs text-ink-subtle">{{ $item['meta'] }}</p>@endif
                                        @if (! empty($item['body']))<p class="mt-2 max-w-reading text-sm text-ink-muted">{{ $item['body'] }}</p>@endif
                                    </div>
                                    @if (! empty($item['badges']) || ! empty($item['self_reported']))
                                        <div class="flex flex-col items-start gap-1.5 sm:max-w-[45%] sm:shrink-0 sm:items-end">
                                            @foreach ($item['badges'] ?? [] as $badge)
                                                <p class="mark-ok"><x-icon name="check" class="size-3.5 shrink-0" />{{ $badge }}</p>
                                            @endforeach
                                            @if (! empty($item['self_reported']))<p class="mark">Self-reported</p>@endif
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if (! empty($section['note']))<p class="mt-3 text-sm text-ink-muted">{{ $section['note'] }}</p>@endif
                    @endif
                </section>
            @empty
                <p class="card text-ink-muted">This member has not added public profile details yet.</p>
            @endforelse
        </div>

        <aside class="min-w-0 space-y-6">
            @if (! empty($mine))
                <section class="card text-sm">
                    <h2 class="eyebrow">Only you see this</h2>
                    <p class="mt-3"><strong>{{ number_format($mine['views']['total']) }}</strong> profile {{ Str::plural('view', $mine['views']['total']) }} in the last {{ $mine['views']['days'] }} days</p>
                    <p class="mt-1">Profile {{ $mine['score'] }}% complete</p>
                    @if ($mine['missing'])<ul class="mt-3 space-y-1.5">@foreach ($mine['missing'] as $item)<li><a href="{{ $item['href'] }}" class="text-brand underline">{{ $item['label'] }}</a></li>@endforeach</ul>@endif
                </section>
            @endif
            <section class="card">
                <h2 class="eyebrow">What has been checked</h2>
                @forelse (collect($sections)->pluck('items')->filter()->collapse()->filter(fn ($i) => ! empty($i['badges'])) as $item)
                    <p class="mt-3 text-sm font-semibold break-words">{{ $item['title'] }}</p>
                    @foreach ($item['badges'] as $badge)<p class="text-sm text-ink-muted">{{ $badge }}</p>@endforeach
                @empty
                    <p class="mt-2 text-sm text-ink-muted">No item on this page has been checked yet.</p>
                @endforelse
                <p class="mt-3 text-sm"><a href="{{ url('/verification-policy') }}" class="text-brand underline">How we verify</a></p>
            </section>
            @if ($citations)
                <section class="card text-sm">
                    <h2 class="eyebrow">Citations</h2>
                    <p class="mt-3"><strong class="text-lg">{{ number_format($citations['citations']) }}</strong> for {{ $citations['works'] }} {{ Str::plural('publication', $citations['works']) }} with confirmed authorship</p>
                    <p class="mt-2 text-xs text-ink-subtle">Counted by <a href="https://openalex.org" rel="noopener" class="underline">{{ $citations['source'] }}</a>, {{ $citations['as_of']->toFormattedDateString() }}. Habits differ between fields, so this does not measure quality.</p>
                </section>
            @endif
            @foreach (collect($sections)->whereIn('key', ['roles', 'subjects', 'interests', 'links', 'contact']) as $section)
                <section class="card" aria-labelledby="s-{{ $section['key'] }}">
                    <h2 id="s-{{ $section['key'] }}" class="eyebrow">{{ $section['label'] }}</h2>
                    @if (isset($section['list']))
                        <ul class="mt-3 space-y-1 text-sm">@foreach ($section['list'] as $entry)<li>{{ $entry }}</li>@endforeach</ul>
                    @endif
                    @if (isset($section['tags']))
                        <ul class="mt-3 flex flex-wrap gap-2">@foreach ($section['tags'] as $tag)<li class="rounded-full bg-paper-alt px-3 py-1 text-sm">{{ $tag }}</li>@endforeach</ul>
                    @endif
                    @if (isset($section['items']))
                        <ul class="mt-3 space-y-2 text-sm">
                            @foreach ($section['items'] as $item)
                                <li>
                                    @if (! empty($item['orcid']))
                                        <x-orcid-id :value="$item['orcid']['value']" :authenticated="$item['orcid']['authenticated']" />
                                    @elseif (! empty($item['url']))
                                        <a href="{{ $item['url'] }}" rel="nofollow ugc noopener" target="_blank" class="text-brand underline">{{ $item['title'] }}</a>
                                    @else
                                        <span class="text-ink-subtle">{{ $item['subtitle'] }}:</span> {{ $item['title'] }}
                                    @endif
                                    @if ($item['meta'] && empty($item['orcid']))<span class="text-xs text-ink-subtle"> ({{ $item['meta'] }})</span>@endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endforeach
            @if (! empty($related))
                <section class="card" aria-labelledby="related">
                    <h2 id="related" class="eyebrow">Related members</h2>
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
