@extends('layouts.public', [
    'title' => $seo['title'],
    'description' => $seo['description'],
    'seoType' => 'article',
    'jsonLd' => $seo['jsonLd'],
    'canonical' => $publication->publicUrl(),
    'robots' => $robots,
    'tinted' => true,
])

@section('content')
    <div class="container-page grid items-start gap-6 py-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <article class="card min-w-0 break-words">
            <div class="mb-4"><x-layout.breadcrumbs :trail="$seo['trail']" /></div>
            <p class="eyebrow">{{ implode(' · ', array_filter([$publication->typeLabel(), $publication->year])) }}</p>
            <h1 class="mt-2 text-2xl font-semibold sm:text-3xl">{{ $publication->title }}</h1>
            @if ($publication->is_retracted)
                <p class="mt-4 rounded-md border border-bad p-3 text-sm text-bad"><strong>Retracted.</strong> The registry says that this publication was retracted, withdrawn or removed. See the publisher's notice.</p>
            @endif
            @if ($authors->isNotEmpty())
                <p class="mt-4 max-w-reading text-ink-muted">{{ $publication->role === 'editor' ? 'Edited by ' : '' }}{{ $authors->join(', ') }}{{ $moreAuthors ? ' and '.number_format($moreAuthors).' more' : '' }}</p>
            @endif
            @if ($place = $publication->citationPlace())<p class="mt-3">{{ $place }}</p>@endif
            @if ($publication->link())<p class="mt-6"><a href="{{ $publication->link() }}" rel="{{ $publication->isTyped() ? 'noopener nofollow ugc' : 'noopener' }}" class="btn-primary">{{ $publication->isTyped() ? 'Open the link' : 'Read at the publisher' }}</a></p>@endif
        </article>

        <aside class="min-w-0 space-y-6">
            <section class="card text-sm">
                <h2 class="eyebrow">Details</h2>
                <dl class="mt-3 space-y-3 break-words">
                    @if ($publication->doi)<div><dt class="text-ink-subtle">DOI</dt><dd><a href="{{ $publication->doiUrl() }}" rel="noopener" class="text-brand underline">{{ $publication->doiUrl() }}</a></dd></div>@endif
                    @if ($publication->publisher)<div><dt class="text-ink-subtle">Publisher</dt><dd>{{ $publication->publisher }}</dd></div>@endif
                    @if ($publication->published_on)<div><dt class="text-ink-subtle">Published</dt><dd>{{ $publication->published_on->toFormattedDateString() }}</dd></div>@endif
                    @if ($publication->license)<div><dt class="text-ink-subtle">Open licence</dt><dd><a href="{{ $publication->license_url }}" rel="noopener" class="text-brand underline">{{ $publication->license }}</a></dd></div>@endif
                    @if ($publication->citations)<div><dt class="text-ink-subtle">Cited by</dt><dd>{{ number_format($publication->citations) }} {{ Str::plural('work', $publication->citations) }}<br><span class="text-xs text-ink-subtle">Counted by <a href="https://openalex.org" rel="noopener" class="underline">OpenAlex</a>, {{ $publication->citations_checked_at?->toFormattedDateString() }}</span></dd></div>@endif
                </dl>
                <p class="mt-4 text-xs text-ink-subtle">@if ($publication->isTyped())Typed by the member who lists it, {{ $publication->synced_at->toFormattedDateString() }}. It has no DOI, so no registry confirms these details.@else Details from {{ $publication->source }}, {{ $publication->synced_at->toFormattedDateString() }}.@endif <a href="{{ route('app.publications.report', $publication->short_id) }}" rel="nofollow" class="underline">Report a problem</a></p>
            </section>
            @if ($subjects->isNotEmpty())
                <section class="card text-sm">
                    <h2 class="eyebrow">Subjects</h2>
                    <ul class="mt-3 space-y-2">@foreach ($subjects as $subject)<li><a href="{{ url('/publications?subject='.$subject['slug']) }}" rel="nofollow" class="text-brand underline">{{ $subject['name'] }}</a><br><span class="text-xs text-ink-subtle">{{ $subject['path'] }}</span></li>@endforeach</ul>
                    <p class="mt-3 text-xs text-ink-subtle">Worked out by <a href="https://openalex.org" rel="noopener" class="underline">OpenAlex</a>, not by the authors.</p>
                </section>
            @endif
            <section class="card text-sm">
                <h2 class="eyebrow">Members who list it</h2>
                <ul class="mt-3 space-y-3">
                    @foreach ($members as $member)
                        <li><a href="{{ $member['url'] }}" class="font-semibold text-brand underline">{{ $member['name'] }}</a><br><span class="text-ink-muted">Listed as {{ $member['listed_as'] }}</span> 
                            @forelse ($member['badges'] as $badge)<p class="font-semibold text-ok">{{ $badge }}</p>@empty<span class="mark">Self-reported</span>@endforelse
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-xs text-ink-subtle">Self-reported means that we have not checked that the member is this author.</p>
            </section>
        </aside>
    </div>
@endsection
