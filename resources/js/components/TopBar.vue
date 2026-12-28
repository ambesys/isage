<script setup>
// Same bars as resources/views/components/layout/header.blade.php and tab-bar.blade.php, for the member area and admin.
// What they contain: Modules\Platform\Services\Navigation. The browser opens, focuses and closes the menus.
import { computed, h } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import BrandMark from './BrandMark.vue';
import NavIcon from './NavIcon.vue';
import { csrfToken } from '../csrf';

const props = defineProps({ admin: { type: Boolean, default: false } });
const page = usePage();
const auth = computed(() => page.props.auth);
const nav = computed(() => page.props.nav);
const unread = computed(() => page.props.unreadNotifications ?? 0);
const me = computed(() => {
    const [mine, rest] = nav.value.me;
    return [page.props.profileUrl ? [{ label: 'View profile', href: page.props.profileUrl }, ...mine] : mine, rest];
});
const tabs = computed(() => [
    { ...nav.value.home, icon: 'home' },
    nav.value.directory.length ? { label: 'Directory', menu: 'directory-menu', look: 'directory-tab', icon: 'users', active: nav.value.directoryActive } : null,
    nav.value.organizations ? { ...nav.value.organizations, icon: 'building-bank' } : null,
    { label: 'Alerts', href: '/app/notifications', icon: 'bell', active: nav.value.alertsActive },
    { label: 'Me', menu: 'me-menu', look: 'me-tab', icon: 'user', active: nav.value.meActive },
].filter(Boolean));
// The bar at the top: the same places for everybody. What belongs to the member is on the right.
const places = computed(() => [...tabs.value.filter((t) => t.look === 'directory-tab' || t.icon === 'building-bank'), ...nav.value.about]);

// Pages of the member area and admin load inside this one. Public pages load as a whole.
const Go = ({ to }, { slots }) => h(/^\/(app|admin)(\/|$)/.test(to.href) ? Link : 'a', { href: to.href, 'aria-current': to.active ? 'page' : undefined }, slots);
Go.props = ['to'];
const close = (e) => { if (e.target.closest('a')) e.currentTarget.hidePopover?.(); };
const item = (i) => ['block rounded px-3 py-2 hover:bg-paper-alt', { 'font-semibold text-brand': i.active }];
</script>

<template>
    <div class="contents">
        <header class="bar-dark sticky top-0 z-40 bg-brand text-white">
            <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-paper focus:text-ink focus:px-3 focus:py-2">Skip to content</a>
            <div class="container-page flex h-16 items-center justify-between gap-2 sm:gap-4">
                <a href="/" aria-label="Public site" class="shrink-0"><BrandMark dark /></a>
                <span v-if="props.admin" class="eyebrow text-white/85">Staff area</span>
                <nav aria-label="Primary" class="ml-auto hidden items-center gap-1 text-sm lg:flex">
                    <template v-for="t in places" :key="t.label">
                        <button v-if="t.menu" type="button" :popovertarget="t.menu" class="directory-toggle rounded-md px-3 py-2 font-medium hover:bg-white/10 hover:text-white" :class="t.active ? 'bg-white/15 text-white' : 'text-white/85'">Directory <span aria-hidden="true">▾</span></button>
                        <Go v-else :to="t" class="rounded-md px-3 py-2 font-medium hover:bg-white/10 hover:text-white" :class="t.active ? 'bg-white/15 text-white' : 'text-white/85'">{{ t.label }}</Go>
                    </template>
                </nav>
                <div class="flex items-center gap-1.5 sm:gap-3">
                    <button type="button" popovertarget="site-search" class="search-toggle flex size-9 items-center justify-center rounded-full border border-white/40 hover:bg-white/10"><NavIcon name="search" class="size-5" /><span class="sr-only">Search</span></button>
                    <Link href="/app/notifications" class="relative hidden size-9 items-center justify-center rounded-full border border-white/40 hover:bg-white/10 lg:flex">
                        <NavIcon name="bell" class="size-5" /><span class="sr-only">Notifications</span>
                        <span v-if="unread" class="absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-paper-alt px-1 text-center text-xs font-semibold leading-5 text-brand">{{ unread > 99 ? '99+' : unread }}<span class="sr-only"> unread</span></span>
                    </Link>
                    <Go :to="nav.home" class="hidden rounded-md px-3 py-2 text-sm font-medium hover:bg-white/10 hover:text-white lg:block" :class="nav.home.active ? 'bg-white/15 text-white' : 'text-white/85'">{{ nav.home.label }}</Go>
                    <button type="button" popovertarget="me-menu" class="me-toggle hidden items-center gap-2 rounded-md p-1 pr-2 text-sm font-semibold hover:bg-white/10 lg:flex" aria-label="Me: your profile, membership and settings">
                        <span aria-hidden="true" class="flex size-9 items-center justify-center rounded-full bg-paper-alt font-serif text-sm text-brand">{{ nav.initials }}</span>
                        <span aria-hidden="true">Me ▾</span>
                    </button>
                </div>
            </div>
            <!-- Same bar as resources/views/components/layout/search-bar.blade.php -->
            <div id="site-search" popover class="search-bar">
                <form action="/search" method="get" role="search" aria-label="Whole site" class="container-page flex gap-2 py-4">
                    <label for="top-q" class="sr-only">Search people, organizations and publications</label>
                    <input id="top-q" name="q" type="search" maxlength="200" autofocus placeholder="Search people, organizations, publications" class="w-full min-w-0 rounded-md border border-line bg-paper px-4 py-2.5 text-base" />
                    <button type="submit" class="btn-primary shrink-0">Search</button>
                </form>
            </div>
            <div id="directory-menu" popover class="nav-menu bg-paper" @click="close">
                <nav aria-label="Directory">
                    <template v-for="(group, n) in nav.directory" :key="n">
                        <hr v-if="n" class="my-1 border-line" />
                        <Go v-for="i in group" :key="i.href" :to="i" :class="item(i)">{{ i.label }}</Go>
                    </template>
                    <div class="lg:hidden">
                        <hr class="my-1 border-line" />
                        <Go v-for="i in [nav.organizations, ...nav.about].filter(Boolean)" :key="i.href" :to="i" :class="item(i)">{{ i.label }}</Go>
                    </div>
                </nav>
            </div>
            <div id="me-menu" popover class="nav-menu bg-paper" @click="close">
                <p class="px-3 py-2 font-semibold break-words">{{ auth?.name }}<span v-if="page.props.memberId" class="block text-xs font-normal text-ink-subtle">{{ page.props.platform.settings.brand.short_name }} ID <span class="font-mono">{{ page.props.memberId }}</span></span></p>
                <hr class="my-1 border-line" />
                <nav aria-label="Me">
                    <template v-for="(group, n) in me" :key="n">
                        <Go v-for="i in group" :key="i.href" :to="i" :class="item(i)">{{ i.label }}</Go>
                        <hr class="my-1 border-line" />
                    </template>
                </nav>
                <form method="post" action="/logout">
                    <input type="hidden" name="_token" :value="csrfToken()" />
                    <button type="submit" class="w-full rounded px-3 py-2 text-left hover:bg-paper-alt">Sign out</button>
                </form>
            </div>
        </header>
        <nav aria-label="Shortcuts" class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-paper pb-[env(safe-area-inset-bottom)] lg:hidden">
            <ul class="grid auto-cols-fr grid-flow-col text-xs">
                <li v-for="t in tabs" :key="t.label">
                    <button v-if="t.menu" type="button" :popovertarget="t.menu" class="relative flex h-15 w-full flex-col items-center justify-center gap-1" :class="[t.look, t.active ? 'font-semibold text-brand' : 'text-ink-muted']"><NavIcon :name="t.icon" class="size-6" />{{ t.label }}</button>
                    <Go v-else :to="t" class="relative flex h-15 w-full flex-col items-center justify-center gap-1" :class="t.active ? 'font-semibold text-brand' : 'text-ink-muted'">
                        <NavIcon :name="t.icon" class="size-6" />{{ t.label }}
                        <span v-if="t.icon === 'bell' && unread" class="absolute left-1/2 top-1 ml-1 min-w-4 rounded-full bg-brand px-1 text-center text-[0.625rem] leading-4 text-white">{{ unread > 99 ? '99+' : unread }}<span class="sr-only"> unread</span></span>
                    </Go>
                </li>
            </ul>
        </nav>
    </div>
</template>
