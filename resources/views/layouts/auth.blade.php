@extends('layouts.public', ['robots' => 'noindex,nofollow', 'tinted' => true])

@section('content')
    <div class="container-page py-8 sm:py-12">
        <x-layout.columns>
            <div class="card sm:p-8">
                <div class="max-w-form">
                    <h1 class="text-3xl font-semibold">@yield('heading')</h1>
                    @hasSection('intro')<p class="mt-2 text-ink-muted">@yield('intro')</p>@endif
                    <div class="mt-6">
                        <x-flash />
                        @yield('form')
                    </div>
                </div>
            </div>
            <x-slot:aside>
                @hasSection('preview')
                    @yield('preview')
                @else
                    <x-art.picture :name="$picture ?? 'desk'" class="hidden h-auto w-full lg:block" />
                @endif
                @yield('aside')
                <section class="card">
                    <h2 class="eyebrow">Need help?</h2>
                    <p class="mt-2 text-sm text-ink-muted">If you cannot sign in or register, <a href="{{ route('contact') }}" class="text-brand underline">contact us</a>. We never ask for your password.</p>
                </section>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
