<script setup>
// Same top bar as resources/views/components/layout/header.blade.php for signed-in members.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import BrandMark from './BrandMark.vue';
import NavIcon from './NavIcon.vue';
import { csrfToken } from '../csrf';

const props = defineProps({ admin: { type: Boolean, default: false } });
const page = usePage();
const auth = computed(() => page.props.auth);
const unread = computed(() => page.props.unreadNotifications ?? 0);
const initials = computed(() => {
    const names = String(auth.value?.name ?? '').split(' ').filter(Boolean).map((n) => [...n][0]);
    return (names.length > 1 ? names[0] + names.at(-1) : (names[0] ?? '')).toUpperCase();
});

const main = [
    { label: 'Home', href: '/app', icon: 'home' },
    { label: 'Profile', href: '/app/profile', icon: 'user' },
    { label: 'Membership', href: '/app/membership', icon: 'id' },
    { label: 'Organizations', href: '/app/organizations' },
];
const alerts = { label: 'Alerts', href: '/app/notifications', icon: 'bell' };
const tabs = [...main.filter((i) => i.icon), alerts];
const settings = [
    { label: 'Verification', href: '/app/verification' },
    { label: 'Privacy', href: '/app/settings/privacy' },
    { label: 'Security', href: '/app/settings/security', full: true }, // may redirect to password confirmation (Blade)
    { label: 'Notification settings', href: '/app/settings/notifications' },
    { label: 'Connections', href: '/app/network/connections' },
    { label: 'Following', href: '/app/network/following' },
    { label: 'Blocked members', href: '/app/network/blocked' },
    { label: 'Your data', href: '/app/settings/data' },
];
const path = computed(() => page.url.split(/[?#]/)[0]);
const isActive = (href) => path.value === href || (href !== '/app' && path.value.startsWith(`${href}/`))
    || (href === '/app/organizations' && path.value.startsWith('/app/org/'));

const open = ref(false);
const root = ref(null);
const trigger = ref(null);
const onClick = (e) => { if (!root.value?.contains(e.target)) open.value = false; };
const onKey = (e) => {
    if (e.key !== 'Escape' || !open.value) return;
    open.value = false;
    trigger.value?.focus();
};
onMounted(() => { document.addEventListener('click', onClick); document.addEventListener('keydown', onKey); });
onBeforeUnmount(() => { document.removeEventListener('click', onClick); document.removeEventListener('keydown', onKey); });
</script>

<template>
    <div ref="root" class="contents">
        <header class="sticky top-0 z-40 border-b border-line bg-paper">
            <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-paper focus:px-3 focus:py-2">Skip to content</a>
            <div class="container-page flex h-16 items-center gap-4">
                <a href="/" aria-label="Public site" class="shrink-0"><BrandMark /></a>
                <span v-if="props.admin" class="eyebrow hidden sm:inline">Administration</span>
                <nav aria-label="Primary" class="ml-auto hidden items-center gap-1 text-sm lg:flex">
                    <Link v-for="i in main" :key="i.href" :href="i.href" class="rounded-md px-3 py-2 font-medium hover:bg-paper-alt hover:text-ink"
                        :class="isActive(i.href) ? 'bg-paper-alt text-brand' : 'text-ink-muted'" :aria-current="isActive(i.href) ? 'page' : undefined">{{ i.label }}</Link>
                </nav>
                <button v-if="!props.admin" type="button" popovertarget="site-search" class="search-toggle ml-auto flex size-9 items-center justify-center rounded-full border border-line hover:bg-paper-alt lg:ml-0"><NavIcon name="search" class="size-5" /><span class="sr-only">Search</span></button>
                <Link href="/app/notifications" class="relative hidden size-9 items-center justify-center rounded-full border border-line hover:bg-paper-alt lg:flex">
                    <NavIcon name="bell" class="size-5" /><span class="sr-only">Notifications</span>
                    <span v-if="unread" class="absolute -right-1.5 -top-1.5 min-w-5 rounded-full bg-brand px-1 text-center text-xs leading-5 text-white">{{ unread > 99 ? '99+' : unread }}<span class="sr-only"> unread</span></span>
                </Link>
                <div class="relative lg:ml-0" :class="{ 'ml-auto': props.admin }">
                    <button ref="trigger" type="button" class="flex items-center gap-2 rounded-md p-1 text-sm font-semibold" aria-label="My account" aria-controls="me-menu" :aria-expanded="open" @click="open = !open">
                        <span aria-hidden="true" class="flex size-9 items-center justify-center rounded-full bg-brand font-serif text-sm text-white">{{ initials }}</span>
                        <span aria-hidden="true" class="hidden lg:inline">Me ▾</span>
                    </button>
                    <div v-show="open" id="me-menu" class="absolute right-0 z-30 mt-2 max-h-[calc(100dvh-9rem)] w-68 overflow-y-auto rounded-md border border-line bg-paper p-2 text-sm shadow-[var(--shadow-card)]">
                        <p class="px-3 py-2 font-semibold">{{ auth?.name }}<span v-if="page.props.memberId" class="block font-mono text-xs text-ink-subtle">{{ page.props.memberId }}</span></p>
                        <hr class="border-line" />
                        <Link v-for="i in props.admin ? [...main, { label: 'Notifications', href: alerts.href }] : main.filter((m) => !m.icon)" :key="i.href" :href="i.href" class="block rounded px-3 py-2 hover:bg-paper-alt lg:hidden">{{ i.label }}</Link>
                        <component :is="i.full ? 'a' : Link" v-for="i in settings" :key="i.href" :href="i.href" class="block rounded px-3 py-2 hover:bg-paper-alt"
                            :class="{ 'font-semibold text-brand': isActive(i.href) }" :aria-current="isActive(i.href) ? 'page' : undefined">{{ i.label }}</component>
                        <hr class="my-1 border-line" />
                        <a v-if="auth?.staff" href="/admin" class="block rounded px-3 py-2 hover:bg-paper-alt">Admin</a>
                        <form method="post" action="/logout">
                            <input type="hidden" name="_token" :value="csrfToken()" />
                            <button type="submit" class="w-full rounded px-3 py-2 text-left hover:bg-paper-alt">Sign out</button>
                        </form>
                    </div>
                </div>
            </div>
            <!-- Same bar as resources/views/components/layout/search-bar.blade.php -->
            <div v-if="!props.admin" id="site-search" popover class="search-bar">
                <form action="/search" method="get" role="search" aria-label="Whole site" class="container-page flex gap-2 py-4">
                    <label for="top-q" class="sr-only">Search people, organizations and publications</label>
                    <input id="top-q" name="q" type="search" maxlength="200" autofocus placeholder="Search people, organizations, publications" class="w-full min-w-0 rounded-md border border-line bg-paper px-4 py-2.5 text-base" />
                    <button type="submit" class="btn-primary shrink-0">Search</button>
                </form>
            </div>
        </header>
        <nav v-if="!props.admin" aria-label="Main" class="fixed inset-x-0 bottom-0 z-40 border-t border-line bg-paper pb-[env(safe-area-inset-bottom)] lg:hidden">
            <ul class="grid grid-cols-5 text-xs">
                <li v-for="i in tabs" :key="i.href">
                    <Link :href="i.href" class="relative flex h-15 flex-col items-center justify-center gap-1" :class="isActive(i.href) ? 'font-semibold text-brand' : 'text-ink-muted'" :aria-current="isActive(i.href) ? 'page' : undefined">
                        <NavIcon :name="i.icon" class="size-6" />{{ i.label }}
                        <span v-if="i.icon === 'bell' && unread" class="absolute left-1/2 top-1 ml-1 min-w-4 rounded-full bg-brand px-1 text-center text-[0.625rem] leading-4 text-white">{{ unread > 99 ? '99+' : unread }}<span class="sr-only"> unread</span></span>
                    </Link>
                </li>
                <li><button type="button" class="flex h-15 w-full flex-col items-center justify-center gap-1 text-ink-muted" aria-controls="me-menu" :aria-expanded="open" @click="open = !open"><NavIcon name="menu" class="size-6" />Menu</button></li>
            </ul>
        </nav>
    </div>
</template>
