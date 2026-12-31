@extends('layouts.public', ['title' => $pageTitle, 'description' => $intro, 'canonical' => $address, 'robots' => $robots, 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), $title => $address])]])

@section('content')
    <div class="container-page space-y-5 py-6">
        <x-art.beside :name="request()->is('journals*') ? 'journals' : 'campus'"><header>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <h1 class="text-2xl font-semibold sm:text-3xl">{{ $title }}</h1>
                @if ($results->total() > 0 || $listings === [])<x-count :number="$results->total()" noun="{{ $noun }}" :found="$chosen !== []" />@endif
            </div>
            <p class="mt-2 max-w-reading text-ink-muted">{{ $intro }}</p>
        </header></x-art.beside>

        <div class="finder">
        @include('partials.directory-filters', ['lists' => 'organizations'])
        <div class="min-w-0 space-y-5">
        @include('partials.directory-empty', ['noun' => $noun, 'nobody' => 'Nothing matches this search', 'elsewhere' => $listings !== [],
            'start' => $source === 'ROR' && $registrySize > 0 ? 'Choose a country to start' : null,
            'empty' => $source === 'ROR' && $registrySize > 0 ? 'You see its universities and colleges from A to Z. Or search all '.number_format($registrySize).' organizations above, by name or number.' : 'Organizations appear here when they join, or when a member names them on a profile.'.($registrySize > 0 ? ' You can also search '.number_format($registrySize).' entries from '.$source.' above, by name or number.' : '')])

        @if ($cards->isNotEmpty())
            @include('search::_organizations')
        @endif

        @include('partials.pages')

        @if ($listings !== [])
            @include('search::_registry')
        @endif

        <p class="text-center text-sm text-ink-subtle">
            Listed by name. Being listed does not mean endorsement, accreditation or a quality rating.
            Is yours missing? <a href="{{ url('/join/organization') }}" class="underline">Add an organization</a>.
        </p>
        </div>
        </div>
    </div>
@endsection
