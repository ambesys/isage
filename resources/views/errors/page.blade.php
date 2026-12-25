@extends('layouts.public', ['robots' => 'noindex,nofollow'])

@section('content')
    <div class="container-page flex max-w-2xl flex-col items-center py-20 text-center">
        <x-art.scene :name="$scene" class="h-36 w-auto" />
        <p class="eyebrow mt-8">Error {{ $code }}</p>
        <h1 class="mt-2 text-3xl font-semibold">{{ $title }}</h1>
        <p class="mt-3 text-ink-muted">{{ $message }}</p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="{{ url('/') }}" class="btn-primary px-6 py-3">Go to the home page</a>
            @foreach ($links ?? [] as $text => $path)
                <a href="{{ url($path) }}" class="btn-secondary px-6 py-3">{{ $text }}</a>
            @endforeach
        </div>
    </div>
@endsection
