{{-- Phones and tablets: the bar at the bottom, the same as in the member area (TopBar.vue). No JavaScript: the browser opens the menus. --}}
@php
    $user = auth()->user();
    $nav = app(\Modules\Platform\Services\Navigation::class)->for(request());
    $here = fn (string $label, string $href, string $icon) => compact('label', 'href', 'icon') + ['active' => $href === '/' ? request()->is('/') : request()->is(ltrim($href, '/'), ltrim($href, '/').'/*')];
    $tabs = $user
        ? array_filter([
            ['icon' => 'home'] + $nav['home'],
            $nav['directory'] ? ['label' => 'Directory', 'menu' => 'directory-menu', 'class' => 'directory-tab', 'icon' => 'users', 'active' => $nav['directoryActive']] : null,
            $nav['organizations'] ? ['icon' => 'building-bank'] + $nav['organizations'] : null,
            ['label' => 'Alerts', 'href' => '/app/notifications', 'icon' => 'bell', 'active' => $nav['alertsActive']],
            ['label' => 'Me', 'menu' => 'me-menu', 'class' => 'me-tab', 'icon' => 'user', 'active' => $nav['meActive']],
        ])
        : [$here('Home', '/', 'home'), $here('Search', '/search', 'search'), $here('Verify', '/verify', 'circle-check'), $here('Membership', '/membership', 'id'), $here('Sign in', '/login', 'user')];
    $unread = $user?->unreadNotifications()->count() ?? 0;
    $look = 'relative flex h-15 w-full flex-col items-center justify-center gap-1';
@endphp
<nav aria-label="Shortcuts" class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-paper pb-[env(safe-area-inset-bottom)] lg:hidden print:hidden">
    <ul class="grid auto-cols-fr grid-flow-col text-xs">
        @foreach ($tabs as $tab)
            <li>
                @isset($tab['menu'])
                    <button type="button" popovertarget="{{ $tab['menu'] }}" @class([$look, $tab['class'], 'font-semibold text-brand' => $tab['active'], 'text-ink-muted' => ! $tab['active']])>
                        <x-icon :name="$tab['icon']" />{{ $tab['label'] }}
                    </button>
                @else
                    <a href="{{ url($tab['href']) }}" @class([$look, 'font-semibold text-brand' => $tab['active'], 'text-ink-muted' => ! $tab['active']]) @if ($tab['active']) aria-current="page" @endif>
                        <x-icon :name="$tab['icon']" />{{ $tab['label'] }}
                        @if ($tab['icon'] === 'bell' && $unread)<span class="absolute left-1/2 top-1 ml-1 min-w-4 rounded-full bg-brand px-1 text-center text-[0.625rem] leading-4 text-white">{{ $unread > 99 ? '99+' : $unread }}<span class="sr-only"> unread</span></span>@endif
                    </a>
                @endisset
            </li>
        @endforeach
    </ul>
</nav>
