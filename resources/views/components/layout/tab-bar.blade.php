{{-- Phones and tablets: the bar at the bottom, like the one in the member area (TopBar.vue). Links only, no JavaScript. --}}
@php
    $user = auth()->user();
    $tabs = $user
        ? [['Home', '/app', 'home'], ['Profile', '/app/profile', 'user'], ['Membership', '/app/membership', 'id'], ['Alerts', '/app/notifications', 'bell'], ['Search', '/search', 'search']]
        : [['Home', '/', 'home'], ['Search', '/search', 'search'], ['Verify', '/verify', 'circle-check'], ['Membership', '/membership', 'id'], ['Sign in', '/login', 'user']];
    $unread = $user?->unreadNotifications()->count() ?? 0;
@endphp
<nav aria-label="Shortcuts" class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-paper pb-[env(safe-area-inset-bottom)] lg:hidden print:hidden">
    <ul class="grid grid-cols-5 text-xs">
        @foreach ($tabs as [$label, $href, $icon])
            @php($active = $href === '/' ? request()->is('/') : request()->is(ltrim($href, '/'), ltrim($href, '/').'/*'))
            <li>
                <a href="{{ url($href) }}" @class(['relative flex h-15 flex-col items-center justify-center gap-1', 'font-semibold text-brand' => $active, 'text-ink-muted' => ! $active]) @if ($active) aria-current="page" @endif>
                    <x-icon :name="$icon" />{{ $label }}
                    @if ($icon === 'bell' && $unread)<span class="absolute left-1/2 top-1 ml-1 min-w-4 rounded-full bg-brand px-1 text-center text-[0.625rem] leading-4 text-white">{{ $unread > 99 ? '99+' : $unread }}<span class="sr-only"> unread</span></span>@endif
                </a>
            </li>
        @endforeach
    </ul>
</nav>
