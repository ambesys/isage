@extends('layouts.public', ['title' => 'h-index calculator', 'description' => 'Work out an h-index from the number of citations of each publication. Free, without an account, and nothing is stored.', 'canonical' => route('tools.h-index'), 'tinted' => true, 'jsonLd' => [\Modules\Shared\Support\JsonLd::breadcrumbs(['Home' => url('/'), 'Free tools' => route('tools'), 'h-index calculator' => route('tools.h-index')])]])

@section('content')
    <div class="container-page py-8 sm:py-10">
        <x-layout.columns>
            <div class="card sm:p-10">
                <nav aria-label="Breadcrumb" class="text-sm text-ink-subtle"><a href="{{ route('tools') }}" class="underline">Free tools</a> / h-index calculator</nav>
                <h1 class="mt-3 text-3xl font-semibold sm:text-4xl">h-index calculator</h1>
                @if ($result)
                    <section aria-labelledby="result" class="mt-6 rounded-md border-l-4 border-brand bg-paper-alt px-5 py-4">
                        <h2 id="result" class="text-xl font-semibold">h-index: {{ $result['h'] }}</h2>
                        <p class="mt-1">{{ $result['h'] === 0 ? 'None of these publications has a citation yet.' : trans_choice('{1} One publication has at least one citation.|[2,*] :count publications have at least :count citations each.', $result['h']) }}</p>
                        <p class="mt-2 text-sm text-ink-muted">{{ number_format($result['works']) }} {{ Str::plural('publication', $result['works']) }} · {{ number_format($result['citations']) }} {{ Str::plural('citation', $result['citations']) }} in total · {{ number_format($result['i10']) }} with 10 or more (i10-index)</p>
                    </section>
                @endif
                <form method="POST" action="{{ route('tools.h-index') }}" class="mt-6 max-w-form space-y-5">
                    @csrf
                    <x-form.field name="citations" label="Citations of each publication" type="textarea" required :value="$text" help="One number for each publication, separated by spaces, commas or new lines. For example: 25, 8, 5, 3, 3. Write 1200, not 1,200." />
                    <button type="submit" class="btn-primary px-6">Calculate</button>
                </form>
            </div>
            <x-slot:aside>
                <section class="card">
                    <h2 class="eyebrow">What it means</h2>
                    <p class="mt-2 text-sm text-ink-muted">An h-index of 5 means that five publications have at least five citations each.</p>
                    <p class="mt-2 text-sm text-ink-muted">It depends on the field, the length of a career and the database used, so it is not a fair way to compare people.</p>
                </section>
                <section class="card">
                    <h2 class="eyebrow">Your numbers</h2>
                    <p class="mt-2 text-sm text-ink-muted">We do not store them. {{ brand('name') }} never shows an h-index on a profile and never sorts members by it.</p>
                </section>
            </x-slot:aside>
        </x-layout.columns>
    </div>
@endsection
