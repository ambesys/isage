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

    if (auth()->check() && page_exists('/experts')) {
        $groups['Explore'][] = ['Reviewers and experts', '/experts'];
    }

    // Signed-in members get the same top bar here as in the member area (TopBar.vue).
    $user = auth()->user();
    $links = $user
        ? [['Home', '/app'], ['Profile', '/app/profile'], ['Network', '/app/network'], ['Membership', '/app/membership'], ['Organizations', '/app/organizations']]
        : [['Membership', '/membership'], ['About', '/about']];
    $unread = $user?->unreadNotifications()->count() ?? 0;
@endphp
<header class="bar-dark sticky top-0 z-40 bg-brand text-white">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-paper focus:text-ink focus:px-3 focus:py-2">Skip to content</a>
    <div class="container-page flex h-16 items-center justify-between gap-2 sm:gap-6">
        <a href="{{ url('/') }}" class="shrink-0" aria-label="{{ brand('name') }} home">
            <x-brand.logo variant="dark" />
        </a>

        <nav aria-label="Primary" class="ml-auto hidden items-center gap-1 text-sm lg:flex">
            @foreach ($groups as $label => $items)
                <details class="group relative">
                    <summary class="cursor-pointer list-none rounded-md px-3 py-2 font-medium text-white/85 hover:bg-white/10 hover:text-white">
                        {{ $label }} <span aria-hidden="true">▾</span>
                    </summary>
                    <ul class="absolute left-0 z-20 mt-1 w-56 rounded-md border border-line bg-paper py-1 shadow-[var(--shadow-card)]">
                        @foreach ($items as [$text, $href])
                            <li><a href="{{ url($href) }}" class="block px-4 py-2 text-ink hover:bg-paper-alt">{{ $text }}</a></li>
                        @endforeach
                    </ul>
                </details>
            @endforeach
            @foreach ($links as [$text, $href])
                <a href="{{ url($href) }}" class="rounded-md px-3 py-2 font-medium text-white/85 hover:bg-white/10 hover:text-white">{{ $text }}</a>
            @endforeach
        </nav>

        <div class="flex items-center gap-1.5 sm:gap-4">
            {{-- The search page has a larger box of its own. --}}
            @if (page_exists('/search') && ! request()->is('search'))
                <button type="button" popovertarget="site-search" class="search-toggle flex size-9 items-center justify-center rounded-full border border-white/40 hover:bg-white/10">
                    <x-icon name="search" class="size-5" /><span class="sr-only">Search</span>
                </button>
            @endif
            @auth
                <a href="{{ url('/app/notifications') }}" class="relative hidden size-9 items-center justify-center rounded-full border border-white/40 hover:bg-white/10 lg:flex">
                    <x-icon name="bell" class="size-5" /><span class="sr-only">Notifications</span>
                    @if ($unread)<span class="absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-paper-alt px-1 text-center text-xs font-semibold leading-5 text-brand">{{ $unread > 99 ? '99+' : $unread }}<span class="sr-only"> unread</span></span>@endif
                </a>
                <details class="relative">
                    <summary class="flex cursor-pointer list-none items-center gap-2 rounded-md p-1 text-sm font-semibold" aria-label="My account">
                        <span aria-hidden="true" class="flex size-9 items-center justify-center rounded-full bg-paper-alt font-serif text-sm text-brand">{{ \Illuminate\Support\Str::of($user->name)->explode(' ')->filter()->map(fn ($n) => mb_substr($n, 0, 1))->pipe(fn ($i) => mb_strtoupper($i->first().($i->count() > 1 ? $i->last() : ''))) }}</span>
                        <span aria-hidden="true" class="hidden lg:inline">Me ▾</span>
                    </summary>
                    <div class="absolute right-0 z-30 mt-2 w-68 rounded-md border border-line bg-paper p-2 text-sm text-ink shadow-[var(--shadow-card)]">
                        <p class="px-3 py-2 font-semibold">{{ $user->name }}@isset($memberId)<span class="block font-mono text-xs text-ink-subtle">{{ $memberId }}</span>@endisset</p>
                        <hr class="border-line">
                        @foreach ([...$links, ['Notifications', '/app/notifications']] as [$text, $href])
                            <a href="{{ url($href) }}" class="block rounded px-3 py-2 hover:bg-paper-alt lg:hidden">{{ $text }}</a>
                        @endforeach
                        @foreach ([['Verification', '/app/verification'], ['Privacy', '/app/settings/privacy'], ['Security', '/app/settings/security'], ['Notification settings', '/app/settings/notifications'], ['Your data', '/app/settings/data']] as [$text, $href])
                            <a href="{{ url($href) }}" class="block rounded px-3 py-2 hover:bg-paper-alt">{{ $text }}</a>
                        @endforeach
                        <hr class="my-1 border-line">
                        @can('admin.access')<a href="{{ url('/admin') }}" class="block rounded px-3 py-2 hover:bg-paper-alt">Admin</a>@endcan
                        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="w-full rounded px-3 py-2 text-left hover:bg-paper-alt">Sign out</button></form>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}" @class(['text-sm font-medium text-white/85 hover:text-white', 'hidden sm:inline' => settings('registration.open')])>Sign in</a>
                @if (settings('registration.open'))
                    <a href="{{ route('join') }}" class="btn-light whitespace-nowrap max-sm:px-3">Join free</a>
                @endif
            @endauth

            @if (! $user || $groups)
            <details class="relative lg:hidden">
                <summary class="btn list-none border border-white/40 hover:bg-white/10" aria-label="Open menu">Menu</summary>
                <div class="absolute right-0 z-30 mt-2 w-72 rounded-md border border-line bg-paper p-4 text-ink shadow-[var(--shadow-card)]">
                    @foreach ($groups as $label => $items)
                        <p class="eyebrow mt-3">{{ $label }}</p>
                        <ul class="mt-1">
                            @foreach ($items as [$text, $href])
                                <li><a href="{{ url($href) }}" class="block py-1.5 text-sm text-ink">{{ $text }}</a></li>
                            @endforeach
                        </ul>
                    @endforeach
                    @guest
                        @foreach ([...$links, ['Sign in', '/login']] as [$text, $href])
                            <a href="{{ url($href) }}" class="block py-1.5 text-sm">{{ $text }}</a>
                        @endforeach
                    @endguest
                </div>
            </details>
            @endif
        </div>
    </div>
    @if (page_exists('/search') && ! request()->is('search'))<x-layout.search-bar />@endif
</header>
