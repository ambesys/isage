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
                    <a href="{{ route('app.profile.edit') }}" class="btn-secondary py-1">Back to my profile</a>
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
            $main = $all->except(['about', 'bio', 'roles', 'subjects', 'interests', 'links']);
            $about = $all->only(['about', 'bio']);
            // Short lists stand side by side, so that a new profile does not look empty.
            $short = $main->filter(fn ($s) => isset($s['items']) && count($s['items']) <= 2)->keys();
            $wide = $short->count() % 2 ? $short->last() : null;
            $edits = $viewer->isOwner && ! $viewer->previewAs;
            $side = ! empty($mine) || ! empty($related) || $citations || ($viewer->isMember && ! $viewer->isOwner && ! $viewer->previewAs);
        @endphp
        <div @class(['grid items-start gap-5 lg:grid-cols-[18rem_minmax(0,1fr)]', 'xl:grid-cols-[18rem_minmax(0,1fr)_18rem]' => $side])>
        {{-- Left: who this is --}}
        <div @class(['min-w-0 space-y-5', 'lg:row-span-2 xl:row-span-1' => $side])>
            <header class="card overflow-hidden p-0 text-center">
                <div data-animate aria-hidden="true" class="h-24 bg-linear-to-br from-brand to-secondary">
                    {{-- Our own drawing: people and their links, on both sides. Nothing runs behind the photo. --}}
                    <svg viewBox="0 0 288 96" preserveAspectRatio="xMidYMid slice" class="size-full text-white" fill="currentColor" focusable="false">
                        <g fill="none" stroke="currentColor" stroke-width="1" opacity="0.35">
                            <path class="draw" pathLength="1" d="M-6 30 24 18 58 38 36 66 6 78" /><path class="draw" pathLength="1" d="M24 18 36 66M58 38 88 14 122 -4" />
                            <path class="draw" pathLength="1" d="M294 22 262 34 230 16 198 -4" /><path class="draw" pathLength="1" d="M262 34 246 68 284 82M230 16 246 68" />
                        </g>
                        <g opacity="0.8"><circle cx="24" cy="18" r="3" /><circle cx="36" cy="66" r="2.5" /><circle cx="88" cy="14" r="2" /><circle cx="6" cy="78" r="2" /><circle cx="230" cy="16" r="2.5" /><circle cx="246" cy="68" r="3" /><circle cx="284" cy="82" r="2" /></g>
                        <g class="text-accent"><circle cx="58" cy="38" r="4" /><circle cx="262" cy="34" r="4" /></g>
                    </svg>
                </div>
                <div class="px-5 pb-5 break-words">
                    <div class="relative mx-auto w-32">
                    @if ($photo_url)
                        <img src="{{ $photo_url }}" alt="Photo of {{ $name }}" width="128" height="128" class="relative mx-auto -mt-16 size-32 rounded-full border border-line bg-paper object-cover ring-4 ring-paper">
                    @else
                        <span aria-hidden="true" class="relative mx-auto -mt-16 flex size-32 items-center justify-center rounded-full bg-secondary font-serif text-4xl font-semibold text-white ring-4 ring-paper">{{ mb_strtoupper(mb_substr($profile->given_name, 0, 1).mb_substr((string) $profile->family_name, 0, 1)) }}</span>
                    @endif
                    @if ($edits)<x-edit-part part="photo" label="photo" class="absolute right-0 bottom-0 border border-line bg-paper shadow-sm" />@endif
                    </div>
                    <h1 class="mt-3 text-2xl font-semibold leading-tight">{{ $profile->titledName() }}@if ($edits)<x-edit-part part="about" label="name, title, headline, place and profile link" class="ml-1 align-middle" />@endif</h1>
                    @if ($profile->user->name_latin && $profile->user->name_latin !== $name)<p class="text-ink-muted">{{ $profile->user->name_latin }}</p>@endif
                    @if ($headline)<p class="mt-1 text-ink-muted">{{ $headline }}</p>@endif
                    @if ($primary_role)<p class="mt-3"><span class="inline-block rounded-full bg-sage-tint px-3 py-1 text-sm font-semibold text-brand">{{ $primary_role }}</span></p>@endif
                    <ul class="mt-3 space-y-1.5 text-sm text-ink-muted">
                        @foreach ($facts as $icon => $fact)<li class="flex items-center justify-center gap-1.5"><x-icon :name="$icon" class="size-4! shrink-0 text-secondary" />{{ $fact }}</li>@endforeach
                        <li class="flex items-center justify-center gap-1.5">@if ($checks->isNotEmpty())<x-icon name="circle-check" class="size-4! shrink-0 text-ok" />@endif{{ $verification_summary }}</li>
                    </ul>
                    @if ($viewer->isOwner)
                        @if ($edits && isset($network))
                            <ul class="mt-4 grid grid-cols-3 border-t border-line pt-3">
                                @foreach ($network as $item)
                                    <li><a href="{{ $item['url'] }}" class="block rounded-md py-1.5 transition-colors hover:bg-sage-tint hover:text-brand"><span class="block text-lg leading-tight font-semibold">{{ number_format($item['count']) }}</span><span class="text-xs text-ink-muted">{{ $item['label'] }}</span></a></li>
                                @endforeach
                            </ul>
                        @endif
                    @elseif (isset($follow))
                        <div class="mt-4 flex flex-wrap justify-center gap-3">
                            <x-follow-button :follow="$follow" />
                            <x-connect-link :connect="$connect" />
                        </div>
                    @endif
                </div>
                @if ($edits)
                    <nav aria-label="My account" class="border-t border-line p-2 text-left text-sm">
                        @foreach (array_filter([
                            ['id', 'Manage membership', route('app.membership.show')],
                            ['users', 'My network', route('app.network.index')],
                            $mine['manages'] ? ['building-bank', 'Organizations I manage', route('app.organizations.index')] : null,
                            ['settings', 'Privacy & settings', route('app.settings.privacy')],
                            ['help-circle', 'Help & support', url('/help')],
                        ]) as [$icon, $label, $href])
                            <a href="{{ $href }}" class="flex min-h-11 items-center gap-3 rounded-md px-3 transition-colors hover:bg-sage-tint hover:text-brand"><x-icon :name="$icon" class="size-5! shrink-0 text-secondary" />{{ $label }}</a>
                        @endforeach
                    </nav>
                @endif
                @if ($all->has('roles') && count($all['roles']['list'] ?? []) > 1)
                    <div class="border-t border-line px-5 py-4 text-left">
                        <div class="flex items-center justify-between gap-2"><h2 id="s-roles" class="eyebrow scroll-mt-24">{{ $all['roles']['label'] }}</h2>@if ($edits)<x-edit-part part="roles" label="academic roles" />@endif</div>
                        <p class="mt-1.5 text-sm">{{ implode(' · ', $all['roles']['list']) }}</p>
                    </div>
                @endif
            </header>
            @foreach ($all->only(['links']) as $section)
                <section class="card p-5" aria-labelledby="s-{{ $section['key'] }}">
                    <div class="flex items-center gap-1"><h2 id="s-{{ $section['key'] }}" class="eyebrow mr-auto flex scroll-mt-24 items-center gap-2"><x-icon :name="$section['icon']" class="size-4! shrink-0 text-secondary" />{{ $section['label'] }}</h2>@if ($edits)<x-edit-part :part="$section['key']" :label="$section['label']" add /><x-edit-part :part="$section['key']" :label="$section['label']" />@endif</div>
                    @if (isset($section['items']))
                        <ul class="mt-3 space-y-1 text-sm">
                            @foreach ($section['items'] as $item)
                                @if (! empty($item['orcid']))
                                    <x-orcid-id :value="$item['orcid']['value']" :authenticated="$item['orcid']['authenticated']" :badges="$item['badges']" />
                                @else
                                    <x-link-row :badges="$item['badges']" :url="$item['url']" :title="$item['title']" :name="$item['icon']['name']" :letters="$item['icon']['letters']" :meta="implode(' · ', array_filter([Str::after((string) parse_url((string) $item['url'], PHP_URL_HOST), 'www.')]))" />
                                @endif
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
                    <div class="flex items-center justify-between gap-2"><h2 id="s-{{ $section['key'] }}" class="scroll-mt-24 text-lg font-semibold">{{ $section['label'] }}</h2>@if ($edits)<x-edit-part part="about" :label="$section['label']" />@endif</div>
                    <p class="mt-2 max-w-reading whitespace-pre-line text-ink-muted">{{ $section['text'] ?? '' }}</p>
                </section>
            @endforeach
            @if ($tags->isNotEmpty())
                <div class="card space-y-4 p-5 md:col-span-2">
                    @foreach ($tags as $section)
                        <section aria-labelledby="s-{{ $section['key'] }}">
                            <div class="flex items-center justify-between gap-2"><h2 id="s-{{ $section['key'] }}" class="scroll-mt-24 text-lg font-semibold">{{ $section['label'] }}</h2>@if ($edits)<x-edit-part :part="$section['key']" :label="$section['label']" />@endif</div>
                            <ul class="mt-2 flex flex-wrap gap-2">@foreach ($section['tags'] ?? [] as $tag)<li class="rounded-full bg-sage-tint px-3 py-1 text-sm">{{ $tag }}</li>@endforeach</ul>
                        </section>
                    @endforeach
                </div>
            @endif
            @foreach ($main as $section)
                @php($timeline = in_array($section['key'], ['affiliations', 'experience', 'qualifications'], true))
                <section data-animate @class(['card min-w-0 self-stretch p-5', 'md:col-span-2' => ! $short->contains($section['key']) || $wide === $section['key']]) aria-labelledby="s-{{ $section['key'] }}">
                    <div class="flex items-center gap-3"><x-icon-tile :name="$section['icon']" /><h2 id="s-{{ $section['key'] }}" class="mr-auto min-w-0 scroll-mt-24 text-lg font-semibold">{{ $section['label'] }}</h2>@if ($edits)<span class="flex shrink-0">@if ($section['key'] !== 'publications')<x-edit-part :part="$section['key']" :label="$section['label']" add />@endif<x-edit-part :part="$section['key']" :label="$section['label']" /></span>@endif</div>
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
                                        @if ($edits && ! empty($item['check_url']))<p class="mt-1 text-sm"><a href="{{ $item['check_url'] }}" class="text-brand underline">Ask for a check<span class="sr-only"> of {{ $item['title'] }}</span></a></p>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if (! empty($section['note']))<p class="mt-3 text-sm text-ink-muted">{{ $section['note'] }}</p>@endif
                    @endif
                </section>
            @endforeach
            @if ($edits && ! empty($mine['empty']))
                <section class="rounded-[var(--radius-card)] border border-dashed border-secondary p-5 md:col-span-2" aria-labelledby="add-parts">
                    <h2 id="add-parts" class="text-lg font-semibold">Add to your profile</h2>
                    <p class="mt-1 text-sm text-ink-muted">Only you see this box. Empty parts are not shown to anyone.</p>
                    <div class="mt-3 flex flex-wrap gap-2">@foreach ($mine['empty'] as $key => $label)<x-edit-part :part="$key" :label="$label" add class="size-auto! gap-1 border border-line bg-paper px-3 py-1.5 text-sm"><x-icon name="plus" class="size-4!" />{{ $label }}</x-edit-part>@endforeach</div>
                </section>
            @elseif ($main->isEmpty() && $about->isEmpty() && $tags->isEmpty())
                <p class="card text-ink-muted md:col-span-2">This member has not added public profile details yet.</p>
            @endif
            <p class="px-1 text-sm text-ink-subtle md:col-span-2">{{ $checks->isEmpty() ? 'No item on this page has been checked yet. ' : 'We checked the items with a check mark. ' }}The member added {{ $checks->isEmpty() ? 'the details' : 'everything else' }}. <a href="{{ url('/verification-policy') }}" class="underline">How we verify</a></p>
        </div>

        {{-- Right: around the profile --}}
        <aside @class(['min-w-0 space-y-5', 'lg:col-start-2 xl:col-start-3' => $side])>
            @if (! empty($mine))
                @if ($pass = $mine['pass'])
                    <section class="overflow-hidden rounded-card bg-brand p-1.5 text-sm text-white shadow-card" aria-labelledby="my-membership">
                        <div class="rounded-md border border-accent p-4">
                            <h2 id="my-membership" class="eyebrow text-white!">My membership</h2>
                            @if ($pass['public_id'])
                                <p class="mt-3 text-xs text-white/85">{{ id_label() }}</p>
                                <p class="font-mono text-lg font-semibold tracking-wider">{{ $pass['public_id'] }}</p>
                            @else
                                <p class="mt-3">Your membership is being set up.</p>
                            @endif
                            @if ($pass['status'] !== 'active')<p class="mt-2">Status: {{ $pass['status_label'] }}</p>@endif
                            <div class="mt-4 grid gap-2">
                                @if ($pass['certificate_ulid'])<a href="{{ route('app.membership.certificates.download', $pass['certificate_ulid']) }}" target="_blank" rel="noopener" class="btn-light">Certificate<span class="sr-only"> (PDF), opens in a new window</span></a>@endif
                                @if ($pass['linkedin'])
                                    <a href="{{ route('app.membership.show') }}" data-edit-part="{{ route('app.membership.popup', 'linkedin') }}" data-edit-height="36rem" class="btn-outline-light"><x-icon name="brand-linkedin" class="size-4!" />Add credential to LinkedIn</a>
                                    <a href="{{ route('app.membership.show') }}" data-edit-part="{{ route('app.membership.popup', 'post') }}" class="btn-outline-light"><x-icon name="share" class="size-4!" />Share a post</a>
                                @endif
                            </div>
                            <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1">@if ($pass['has_card'])<a href="{{ route('app.membership.card', 'card') }}" target="_blank" rel="noopener" class="underline">Member card<span class="sr-only"> (PDF), opens in a new window</span></a>@endif<a href="{{ route('app.membership.show') }}" class="underline">Manage</a></p>
                            <p class="mt-3 text-xs text-white/85">Only you see this box.</p>
                        </div>
                    </section>
                @endif
                <section class="card p-5 text-sm">
                    <h2 class="eyebrow">Only you see this</h2>
                    <p class="mt-3">Profile {{ $mine['score'] }}% complete</p>
                    @if ($mine['missing'])<ul class="mt-2 space-y-1.5">@foreach ($mine['missing'] as $item)<li><a href="{{ url($item['href']) }}" class="text-brand underline">{{ $item['label'] }}</a></li>@endforeach</ul>@endif
                    <p class="mt-3"><strong>{{ number_format($mine['views']['total']) }}</strong> profile {{ Str::plural('view', $mine['views']['total']) }} in the last {{ $mine['views']['days'] }} days</p>
                    <ul class="mt-3 space-y-1.5 border-t border-line pt-3">
                        <li><a href="{{ route('app.profile.preview', ['as' => 'public']) }}" class="text-brand underline">See it as a visitor</a></li>
                        <li><a href="{{ url('/app/profile/verification') }}" class="text-brand underline">My verification requests</a></li>
                        <li><a href="{{ route('app.profile.import') }}" class="text-brand underline">Fill in from my résumé or ORCID</a></li>
                        @if ($mine['contact'])<li><x-edit-part part="contact" label="old contact details" class="size-auto! justify-start rounded-none text-brand underline hover:bg-transparent">Remove old contact details</x-edit-part></li>@endif
                    </ul>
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
    @if ($edits)
        <dialog data-profile-edit @if ($mine['open']) data-open="{{ $mine['open'] }}" @endif aria-label="My profile" class="m-auto h-[min(48rem,calc(100dvh-2rem))] w-[min(46rem,calc(100%-1rem))] overflow-hidden rounded-[var(--radius-card)] border border-line bg-paper-alt p-0 shadow-xl backdrop:bg-ink/50">
            <iframe title="My profile" class="size-full border-0"></iframe>
        </dialog>
    @endif
    @endif
@endsection
