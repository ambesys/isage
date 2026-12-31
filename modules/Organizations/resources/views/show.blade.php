@extends('layouts.public', [
    'title' => $seo['title'],
    'description' => $seo['description'],
    'seoImage' => $seo['image'],
    'jsonLd' => $seo['jsonLd'],
    'canonical' => route('organizations.show', $organization->slug),
    'robots' => $robots,
    'tinted' => true,
])

@section('content')
    <div class="container-page space-y-6 py-8">
        <x-layout.breadcrumbs :trail="$seo['trail']" />
        <header class="card p-2"><div class="seal-frame flex flex-col gap-6 p-6 sm:flex-row sm:items-center sm:p-8">
            @if ($organization->logo)
                <img src="{{ $organization->logo->url() }}" alt="Logo of {{ $organization->official_name }}" class="h-24 w-24 rounded-md border border-line bg-paper object-contain p-2">
            @endif
            <div>
                <p class="eyebrow">{{ $organization->type->name }}</p>
                <h1 class="mt-1 text-3xl font-semibold sm:text-4xl">{{ $organization->official_name }}</h1>
                <p class="mt-2 text-ink-muted">{{ implode(', ', array_filter([$organization->city, $organization->region, $organization->countryName()])) }}</p>
                @if ($claimed)<p class="mt-3 inline-flex rounded-full border border-line bg-paper px-3 py-1 text-xs text-ink-muted">
                    {{ ($organization->verification_status === 'verified' ? 'Verified organization' : 'Profile approved · verification pending') }}
                </p>@endif
            </div>
            @isset($follow)<x-follow-button :follow="$follow" class="shrink-0 self-start sm:ml-auto sm:self-center" />@endisset
        </div></header>

        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <div class="min-w-0 space-y-6">
            @if ($claimed && ! $organization->description && ! ($organization->type->hasSection('departments') && $organization->departments->isNotEmpty()))
                <p class="card text-ink-muted">This organization has not added a description yet.</p>
            @endif
            @unless ($claimed)
                <p class="px-1 text-sm text-ink-subtle">Details from <a href="https://ror.org" rel="noopener" class="underline">ROR</a>, the public registry of research organizations. The organization does not manage this page.</p>
            @endunless

            @if ($organization->description)
                <section class="card" aria-labelledby="about">
                    <h2 id="about" class="text-xl font-semibold">About</h2>
                    <p class="mt-3 max-w-reading whitespace-pre-line text-ink-muted">{{ $organization->description }}</p>
                </section>
            @endif

            @if ($organization->type->hasSection('departments') && $organization->departments->isNotEmpty())
                <section class="card" aria-labelledby="units">
                    <h2 id="units" class="text-xl font-semibold">Faculties, departments &amp; units</h2>
                    <ul class="mt-1 divide-y divide-line">
                        @foreach ($organization->departments as $department)
                            <li class="py-4 last:pb-0">
                                <p class="font-semibold">{{ $department->name }}</p>
                                <p class="text-xs text-ink-subtle">{{ \Modules\Organizations\Models\OrganizationDepartment::KINDS[$department->kind] ?? $department->kind }}</p>
                                @if ($department->description)<p class="mt-1 text-sm text-ink-muted">{{ $department->description }}</p>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($people)
                <section class="card" aria-labelledby="people">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="people" class="text-xl font-semibold">People</h2>
                        <a href="{{ $people['url'] }}" rel="nofollow" class="text-sm text-brand underline">{{ $people['total'] > count($people['people']) ? 'See all '.number_format($people['total']) : 'Search these people' }}</a>
                    </div>
                    <p class="mt-1 text-sm text-ink-muted">Members who say that they work or study here now.</p>
                    @if ($people['people'])
                    <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach ($people['people'] as $person)
                            <li class="min-w-0 break-words text-sm"><a href="{{ $person['url'] }}" class="font-semibold text-brand underline">{{ $person['name'] }}</a>@if ($person['position'])<br>{{ $person['position'] }}@endif
                                @if ($person['confirmed'])<br><span class="text-xs font-semibold text-ok">{{ $person['confirmed'] }}</span>@else<br><span class="text-xs text-ink-subtle">Self-reported</span>@endif</li>
                        @endforeach
                    </ul>
                    @endif
                </section>
            @endif
        </div>

        <aside class="min-w-0 space-y-6">
            <section class="card">
                <h2 class="eyebrow">Details</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    @if ($organization->website_url)
                        <div><dt class="text-ink-subtle">Website</dt><dd><a href="{{ $organization->website_url }}" rel="noopener" target="_blank" class="text-brand underline">{{ parse_url($organization->website_url, PHP_URL_HOST) }}</a></dd></div>
                    @endif
                    @if ($organization->established_year)
                        <div><dt class="text-ink-subtle">Established</dt><dd>{{ $organization->established_year }}</dd></div>
                    @endif
                    @if ($organization->public_email)
                        <div><dt class="text-ink-subtle">Contact</dt><dd>{{ $organization->public_email }}</dd></div>
                    @endif
                    @foreach ($identifiers as $identifier)
                        <div><dt class="text-ink-subtle">{{ $identifier['label'] }}</dt><dd><a href="{{ $identifier['url'] }}" rel="{{ $identifier['note'] === 'Self-reported' ? 'nofollow ugc noopener' : 'noopener' }}" target="_blank" class="inline-block break-all py-1 text-brand underline">{{ $identifier['value'] }}</a>@if ($identifier['note']) <span class="text-xs text-ink-subtle">({{ $identifier['note'] }})</span>@endif</dd></div>
                    @endforeach
                    @if ($organization->parent)
                        <div><dt class="text-ink-subtle">Part of</dt><dd>{{ $organization->parent->official_name }}</dd></div>
                    @endif
                </dl>
            </section>
            <section class="card">
                <h2 class="text-lg font-semibold">Do you work or study here?</h2>
                <p class="mt-2 text-sm text-ink-muted">Add it to your profile. No approval is needed.</p>
                <a href="{{ route('app.profile.affiliations', ['add' => 'affiliations', 'organization' => $organization->ulid]) }}" rel="nofollow" class="btn-primary mt-4">Add to my profile</a>
            </section>
            @if ($claimable)
                <section class="px-2 text-sm">
                    <h2 class="font-semibold">Official representatives only</h2>
                    <p class="mt-1 text-ink-muted">If the organization asked you to run its page, you can ask to manage it. Our staff check every request.</p>
                    <a href="{{ route('app.organizations.claim', ['organization' => $organization->ulid]) }}" rel="nofollow" class="mt-1 inline-block text-ink-muted underline">Claim this page</a>
                </section>
            @endif
            <p class="text-sm"><a href="{{ route('contact', ['page' => '/'.request()->path()]) }}" rel="nofollow" class="text-ink-muted underline">Report a problem with this page</a></p>
            <p class="text-xs text-ink-subtle">Listing an organization does not mean endorsement, accreditation or a quality rating.</p>
        </aside>
        </div>
    </div>
@endsection
