@php
    // Navigation groups — docs/NAVIGATION_AND_PERMISSIONS.md §1.
    // Links to pages that are not built yet stay hidden until their route exists.
    $groups = [
        'Explore' => [
            ['Researchers', '/researchers'],
            ['Educators', '/educators'],
            ['Institutions', '/institutions'],
            ['Journals', '/journals'],
            ['Publishers', '/publishers'],
            ['Publications', '/publications'],
            ['Research groups', '/research-groups'],
        ],
        'Community' => [
            ['Collaborations', '/collaborations'],
            ['Discussions', '/discussions'],
            ['Questions', '/questions'],
            ['Opportunities', '/opportunities'],
            ['Events', '/events'],
        ],
    ];
    $groups = array_filter(array_map(fn ($items) => array_filter($items, fn ($item) => page_exists($item[1])), $groups));
@endphp
<header class="border-b border-line bg-paper">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-paper focus:px-3 focus:py-2">Skip to content</a>
    <div class="container-page flex h-16 items-center justify-between gap-6">
        <a href="{{ url('/') }}" class="shrink-0" aria-label="{{ brand('name') }} home">
            <x-brand.logo />
        </a>

        <nav aria-label="Primary" class="hidden items-center gap-1 text-sm lg:flex">
            @foreach ($groups as $label => $items)
                <details class="group relative">
                    <summary class="cursor-pointer list-none rounded-md px-3 py-2 font-medium text-ink-muted hover:bg-paper-alt hover:text-ink">
                        {{ $label }} <span aria-hidden="true" class="text-ink-subtle">▾</span>
                    </summary>
                    <ul class="absolute left-0 z-20 mt-1 w-56 rounded-md border border-line bg-paper py-1 shadow-[var(--shadow-card)]">
                        @foreach ($items as [$text, $href])
                            <li><a href="{{ url($href) }}" class="block px-4 py-2 text-ink hover:bg-paper-alt">{{ $text }}</a></li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
            <a href="{{ url('/membership') }}" class="rounded-md px-3 py-2 font-medium text-ink-muted hover:bg-paper-alt hover:text-ink">Membership</a>
            <a href="{{ url('/about') }}" class="rounded-md px-3 py-2 font-medium text-ink-muted hover:bg-paper-alt hover:text-ink">About</a>
        </nav>

        <div class="flex items-center gap-2">
            @if (page_exists('/search'))
                <a href="{{ url('/search') }}" class="btn-secondary hidden sm:inline-flex" aria-label="Search">Search</a>
            @endif
            @auth
                <a href="{{ route('app.dashboard') }}" class="btn-primary">My account</a>
                <form method="POST" action="{{ route('logout') }}" class="hidden sm:block">
                    @csrf
                    <button type="submit" class="text-sm font-medium text-ink-muted hover:text-ink">Sign out</button>
                </form>
            @else
                <a href="{{ route('login') }}" @class(['text-sm font-medium text-ink-muted hover:text-ink', 'hidden sm:inline' => settings('registration.open')])>Sign in</a>
                @if (settings('registration.open'))
                    <a href="{{ route('join') }}" class="btn-primary">Join free</a>
                @endif
            @endauth

            <details class="relative lg:hidden">
                <summary class="btn-secondary list-none" aria-label="Open menu">Menu</summary>
                <div class="absolute right-0 z-30 mt-2 w-72 rounded-md border border-line bg-paper p-4 shadow-[var(--shadow-card)]">
                    @if (page_exists('/search'))
                        <form action="{{ url('/search') }}" method="get" role="search" class="mb-4">
                            <label for="mobile-q" class="sr-only">Search</label>
                            <input id="mobile-q" name="q" type="search" placeholder="Search…" class="w-full rounded-md border border-line px-3 py-2 text-sm">
                        </form>
                    @endif
                    @foreach ($groups as $label => $items)
                        <p class="eyebrow mt-3">{{ $label }}</p>
                        <ul class="mt-1">
                            @foreach ($items as [$text, $href])
                                <li><a href="{{ url($href) }}" class="block py-1.5 text-sm text-ink">{{ $text }}</a></li>
                            @endforeach
                        </ul>
                    @endforeach
                    <hr class="my-3 border-line">
                    <a href="{{ url('/membership') }}" class="block py-1.5 text-sm">Membership</a>
                    <a href="{{ url('/about') }}" class="block py-1.5 text-sm">About</a>
                    @auth
                        <a href="{{ route('app.dashboard') }}" class="block py-1.5 text-sm">My account</a>
                    @else
                        <a href="{{ route('login') }}" class="block py-1.5 text-sm">Sign in</a>
                    @endauth
                </div>
            </details>
        </div>
    </div>
</header>
