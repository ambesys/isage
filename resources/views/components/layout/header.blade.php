@php
    // One bar for every page. Signed-in members get the same one in the member area (TopBar.vue).
    // What it contains: Modules\Platform\Services\Navigation.
    $user = auth()->user();
    $nav = app(\Modules\Platform\Services\Navigation::class)->for(request());
    $unread = $user?->unreadNotifications()->count() ?? 0;
    $places = array_filter([$user ? $nav['home'] : null, 'directory' => $nav['directory'] ? true : null, $nav['organizations'],
        ...($user ? [] : [['label' => 'Membership', 'href' => '/membership', 'active' => request()->is('membership')], ['label' => 'About', 'href' => '/about', 'active' => request()->is('about')]])]);
    $searchable = page_exists('/search') && ! request()->is('search'); // The search page has a larger box of its own.
    $link = 'block rounded px-3 py-2 hover:bg-paper-alt';
@endphp
<header class="bar-dark sticky top-0 z-40 bg-brand text-white">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-paper focus:text-ink focus:px-3 focus:py-2">Skip to content</a>
    <div class="container-page flex h-16 items-center justify-between gap-2 sm:gap-4">
        <a href="{{ url('/') }}" class="shrink-0" aria-label="{{ brand('name') }} home">
            <x-brand.logo variant="dark" />
        </a>

        <nav aria-label="Primary" class="ml-auto hidden items-center gap-1 text-sm lg:flex">
            @foreach ($places as $key => $place)
                @if ($key === 'directory')
                    <button type="button" popovertarget="directory-menu" @class(['directory-toggle rounded-md px-3 py-2 font-medium hover:bg-white/10 hover:text-white', $nav['directoryActive'] ? 'bg-white/15 text-white' : 'text-white/85'])>Directory <span aria-hidden="true">▾</span></button>
                @else
                    <a href="{{ url($place['href']) }}" @class(['rounded-md px-3 py-2 font-medium hover:bg-white/10 hover:text-white', $place['active'] ? 'bg-white/15 text-white' : 'text-white/85']) @if ($place['active']) aria-current="page" @endif>{{ $place['label'] }}</a>
                @endif
            @endforeach
        </nav>

        <div class="flex items-center gap-1.5 sm:gap-3">
            @if ($searchable)
                <button type="button" popovertarget="site-search" class="search-toggle flex size-9 items-center justify-center rounded-full border border-white/40 hover:bg-white/10">
                    <x-icon name="search" class="size-5" /><span class="sr-only">Search</span>
                </button>
            @endif
            @auth
                <a href="{{ url('/app/notifications') }}" class="relative hidden size-9 items-center justify-center rounded-full border border-white/40 hover:bg-white/10 lg:flex">
                    <x-icon name="bell" class="size-5" /><span class="sr-only">Notifications</span>
                    @if ($unread)<span class="absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-paper-alt px-1 text-center text-xs font-semibold leading-5 text-brand">{{ $unread > 99 ? '99+' : $unread }}<span class="sr-only"> unread</span></span>@endif
                </a>
                <button type="button" popovertarget="me-menu" class="me-toggle hidden items-center gap-2 rounded-md p-1 pr-2 text-sm font-semibold hover:bg-white/10 lg:flex" aria-label="Me: your profile, membership and settings">
                    <span aria-hidden="true" class="flex size-9 items-center justify-center rounded-full bg-paper-alt font-serif text-sm text-brand">{{ $nav['initials'] }}</span>
                    <span aria-hidden="true">Me ▾</span>
                </button>
            @else
                <a href="{{ route('login') }}" @class(['text-sm font-medium text-white/85 hover:text-white', 'hidden sm:inline' => settings('registration.open')])>Sign in</a>
                @if (settings('registration.open'))
                    <a href="{{ route('join') }}" class="btn-light whitespace-nowrap max-sm:px-3">Join free</a>
                @endif
                <button type="button" popovertarget="directory-menu" class="btn border border-white/40 hover:bg-white/10 lg:hidden">Menu</button>
            @endauth
        </div>
    </div>

    @if ($searchable)<x-layout.search-bar />@endif

    <div id="directory-menu" popover @class(['nav-menu bg-paper', 'is-top' => ! $user])>
        <nav aria-label="Directory">
            @foreach ($nav['directory'] as $group)
                @if (! $loop->first)<hr class="my-1 border-line">@endif
                @foreach ($group as $item)
                    <a href="{{ url($item['href']) }}" @class([$link, 'font-semibold text-brand' => $item['active']]) @if ($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
                @endforeach
            @endforeach
            @guest
                <div class="lg:hidden">
                    <hr class="my-1 border-line">
                    @foreach ($places as $key => $place)
                        @if ($key !== 'directory')<a href="{{ url($place['href']) }}" class="{{ $link }}">{{ $place['label'] }}</a>@endif
                    @endforeach
                    <a href="{{ route('login') }}" class="{{ $link }}">Sign in</a>
                </div>
            @endguest
        </nav>
    </div>
    @auth
        <div id="me-menu" popover class="nav-menu bg-paper">
            <p class="px-3 py-2 font-semibold break-words">{{ $user->name }}@isset($memberId)<span class="block text-xs font-normal text-ink-subtle">{{ id_label() }} <span class="font-mono">{{ $memberId }}</span></span>@endisset</p>
            <hr class="my-1 border-line">
            <nav aria-label="Me">
                @isset($profileUrl)<a href="{{ $profileUrl }}" class="{{ $link }}">View profile</a>@endisset
                @foreach ($nav['me'] as $group)
                    @foreach ($group as $item)
                        <a href="{{ url($item['href']) }}" @class([$link, 'font-semibold text-brand' => $item['active']]) @if ($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
                    @endforeach
                    <hr class="my-1 border-line">
                @endforeach
            </nav>
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="w-full rounded px-3 py-2 text-left hover:bg-paper-alt">Sign out</button></form>
        </div>
    @endauth
</header>
