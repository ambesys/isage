@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => $robots, 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), $title => $address])]])

@section('content')
    <div class="container-page space-y-6 py-8">
        <header>
            <h1 class="text-3xl font-semibold sm:text-4xl">{{ $title }}</h1>
            <p class="mt-2 max-w-reading text-ink-muted">{{ $intro }}</p>
        </header>

        @include('partials.directory-filters', ['noun' => 'organization', 'nobody' => 'Nothing matches this search', 'empty' => 'Organizations appear here when they join, or when a member names them on a profile.'])

        @if ($cards->isNotEmpty())
            @include('search::_organizations')
        @endif

        @include('partials.pages')

        <p class="text-center text-sm text-ink-subtle">
            Listed by name. Being listed does not mean endorsement, accreditation or a quality rating.
            Is yours missing? <a href="{{ url('/join/organization') }}" class="underline">Add an organization</a>.
        </p>
    </div>
@endsection
