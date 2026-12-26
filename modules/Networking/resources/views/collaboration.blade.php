@extends('layouts.public', ['title' => $post->title, 'description' => Str::limit($post->description, 150), 'canonical' => $post->url(), 'robots' => 'noindex,follow', 'tinted' => true])

@section('content')
    <div class="container-page grid items-start gap-6 py-8 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
        <article class="card min-w-0 break-words">
            <p class="text-sm"><a href="{{ route('collaborations.index') }}" class="text-brand underline">All collaboration requests</a></p>
            <p class="eyebrow mt-4">{{ \Modules\Networking\Models\CollaborationRequest::TYPES[$post->type] }}</p>
            <h1 class="mt-2 text-2xl font-semibold sm:text-3xl">{{ $post->title }}</h1>
            <p class="mt-4 max-w-reading whitespace-pre-line">{{ $post->description }}</p>
            @if ($post->expertise)
                <h2 class="mt-6 text-lg font-semibold">Expertise needed</h2>
                <p class="mt-2 max-w-reading whitespace-pre-line text-ink-muted">{{ $post->expertise }}</p>
            @endif
        </article>

        <aside class="min-w-0 space-y-6">
            <section class="card break-words text-sm">
                <h2 class="eyebrow">Posted by</h2>
                <p class="mt-3"><a href="{{ $post->profile->publicUrl() }}" class="text-base font-semibold text-brand underline">{{ $post->profile->display_name }}</a></p>
                @if ($post->profile->headline)<p class="text-ink-muted">{{ $post->profile->headline }}</p>@endif
                @if ($mine)
                    <div class="mt-4 flex flex-wrap gap-3">
                        <a href="{{ route('app.network.collaborations.replies', $post->ulid) }}" class="btn-primary">See replies</a>
                        <a href="{{ route('app.network.collaborations.edit', $post->ulid) }}" class="btn-secondary">Edit your request</a>
                    </div>
                @elseif ($replied)
                    <p class="mt-3 text-ink-muted">You replied to this request. <a href="{{ route('app.network.collaborations') }}" class="text-brand underline">See your replies</a></p>
                @else
                    <a href="{{ route('app.network.collaborations.reply', $post->ulid) }}" rel="nofollow" class="btn-primary mt-4">{{ auth()->check() ? 'Reply to this request' : 'Sign in to reply' }}</a>
                @endif
            </section>
            <section class="card text-sm">
                <h2 class="eyebrow">Details</h2>
                <dl class="mt-3 space-y-3 break-words">
                    <div><dt class="text-ink-subtle">How</dt><dd>{{ $post->place() }}</dd></div>
                    <div><dt class="text-ink-subtle">Subjects</dt>@foreach ($post->subjects as $subject)<dd><a href="{{ route('collaborations.index', ['subject' => $subject->slug]) }}" rel="nofollow" class="text-brand underline">{{ $subject->name }}</a></dd>@endforeach</div>
                    <div><dt class="text-ink-subtle">Posted</dt><dd>{{ $post->published_at->toFormattedDateString() }}</dd></div>
                    @if ($post->deadline)<div><dt class="text-ink-subtle">Deadline</dt><dd>{{ $post->deadline->toFormattedDateString() }}</dd></div>@endif
                </dl>
                <p class="mt-4 text-xs text-ink-subtle">Written by the member. We do not check or support the project.</p>
            </section>
            @if (auth()->user()?->isActive() && ! $mine)
                <p class="px-2 text-sm"><a href="{{ route('app.report', ['username' => $post->profile->username, 'post' => $post->ulid]) }}" rel="nofollow" class="text-ink-muted underline">Report this request</a></p>
            @endif
        </aside>
    </div>
@endsection
