@extends('layouts.public', ['robots' => 'noindex,nofollow'])

@section('content')
    <div class="container-page py-12 sm:py-16">
        <div class="mx-auto {{ $width ?? 'max-w-md' }}">
            <h1 class="text-3xl font-semibold">@yield('heading')</h1>
            @hasSection('intro')<p class="mt-2 text-ink-muted">@yield('intro')</p>@endif
            <div class="card mt-8">
                <x-flash />
                @yield('form')
            </div>
            @yield('after')
        </div>
    </div>
@endsection
