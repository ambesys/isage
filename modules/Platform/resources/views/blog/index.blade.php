@extends('layouts.public', ['title' => 'Blog', 'description' => 'News from '.brand('name').': what is new for members, and how to use it.', 'canonical' => $posts->currentPage() > 1 ? $posts->url($posts->currentPage()) : route('blog.index'), 'robots' => $posts->isEmpty() ? 'noindex,follow' : null, 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), 'Blog' => route('blog.index')])]])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ url('/') }}" class="underline">Home</a> / Blog</nav>
        <h1 class="mt-3 text-4xl font-semibold">Blog</h1>
        <p class="mt-2 max-w-reading text-ink-muted">What is new on {{ brand('name') }}, and how to use it.</p>
        @if ($posts->isEmpty())
            <p class="card mt-6">No posts yet.</p>
        @else
            <ul class="mt-6 grid gap-5 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($posts as $post)
                    <li class="card relative flex flex-col border-t-4 border-t-accent hover:shadow-md">
                        <p class="text-sm text-ink-subtle"><time datetime="{{ $post->happened_on->toDateString() }}">{{ $post->happened_on->isoFormat('D MMMM YYYY') }}</time></p>
                        <h2 class="mt-2 text-xl font-semibold"><a href="{{ route('blog.show', $post->slug) }}" class="after:absolute after:inset-0 hover:underline">{{ $post->title }}</a></h2>
                        <p class="mt-2 text-ink-muted">{{ $post->summary }}</p>
                    </li>
                @endforeach
            </ul>
            <div class="mt-6">{{ $posts->links() }}</div>
        @endif
    </div>
@endsection
