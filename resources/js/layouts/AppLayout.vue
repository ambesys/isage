<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import BrandMark from '../components/BrandMark.vue';
import FlashMessages from '../components/FlashMessages.vue';
import { csrfToken } from '../csrf';

defineProps({ title: { type: String, required: true } });
const page = usePage();
const auth = computed(() => page.props.auth);
const brandName = computed(() => page.props.platform.settings.brand.name);

const unread = computed(() => page.props.unreadNotifications ?? 0);
const nav = computed(() => [
    { label: 'Dashboard', href: '/app' },
    { label: 'My profile', href: '/app/profile' },
    { label: 'Membership', href: '/app/membership' },
    { label: 'Verification', href: '/app/verification' },
    { label: 'Organizations', href: '/app/organizations' },
    { label: 'Notifications', href: '/app/notifications', badge: unread.value },
    { label: 'Security', href: '/app/settings/security', full: true }, // may redirect to password confirmation (Blade)
    { label: 'Privacy', href: '/app/settings/privacy' },
    { label: 'Notification settings', href: '/app/settings/notifications' },
    { label: 'Your data', href: '/app/settings/data' },
]);
const isActive = (href) => (href === '/app' ? page.url === '/app' : page.url.startsWith(href));
</script>

<template>
    <Head :title="`${title} · ${brandName}`" />
    <div class="min-h-screen bg-paper-alt">
        <header class="border-b border-line bg-paper">
            <div class="container-page flex h-16 items-center justify-between gap-4">
                <a href="/" aria-label="Public site"><BrandMark /></a>
                <div class="flex items-center gap-3 text-sm">
                    <a v-if="auth?.staff" href="/admin" class="btn-secondary">Admin</a>
                    <span class="hidden text-ink-muted sm:inline">{{ auth?.name }}</span>
                    <form method="post" action="/logout">
                        <input type="hidden" name="_token" :value="csrfToken()" />
                        <button type="submit" class="text-ink-muted underline hover:text-ink">Sign out</button>
                    </form>
                </div>
            </div>
        </header>
        <div v-if="auth && auth.pending_deletion" role="alert" class="border-b border-warn bg-paper">
            <p class="container-page py-3 text-sm text-warn">Your account is scheduled for deletion. You can still cancel this on the <a href="/app/settings/data" class="underline">Your data</a> page.</p>
        </div>
        <div v-else-if="auth && !auth.active" role="alert" class="border-b border-bad bg-paper">
            <p class="container-page py-3 text-sm text-bad">Your account is restricted. You can view your information but cannot make changes. Please contact support.</p>
        </div>
        <div class="container-page grid grid-cols-1 gap-8 py-8 md:grid-cols-[13rem_1fr]">
            <nav aria-label="Account" class="md:sticky md:top-6 md:self-start">
                <ul class="relative flex gap-1 overflow-x-auto md:flex-col">
                    <li v-for="item in nav" :key="item.href">
                        <component :is="item.full ? 'a' : Link" :href="item.href" class="block whitespace-nowrap rounded-md px-3 py-2 text-sm"
                            :class="isActive(item.href) ? 'bg-paper font-semibold text-ink shadow-[var(--shadow-card)]' : 'text-ink-muted hover:bg-paper'"
                            :aria-current="isActive(item.href) ? 'page' : undefined">{{ item.label }}<span v-if="item.badge" class="ml-2 rounded-full bg-brand px-2 text-xs text-white">{{ item.badge }}<span class="sr-only"> unread</span></span></component>
                    </li>
                </ul>
            </nav>
            <main id="main" class="min-w-0">
                <h1 class="mb-6 text-3xl font-semibold">{{ title }}</h1>
                <FlashMessages />
                <slot />
            </main>
        </div>
    </div>
</template>
