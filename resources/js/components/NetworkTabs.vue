<script setup>
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const tabs = [
    { label: 'Connections', href: '/app/network/connections' },
    { label: 'Following', href: '/app/network/following' },
    { label: 'Collaborations', href: '/app/network/collaborations' },
    { label: 'Blocked', href: '/app/network/blocked' },
    { label: 'Notifications', href: '/app/network/notifications' },
];
const current = (href) => `${page.url.split(/[?#]/)[0]}/`.startsWith(`${href}/`);
</script>

<template>
    <nav aria-label="My network" class="mb-6 flex flex-wrap gap-2 text-sm font-medium">
        <Link v-for="t in tabs" :key="t.href" :href="t.href" class="rounded-md border px-3 py-2" :class="current(t.href) ? 'border-brand bg-brand text-white' : 'border-line bg-paper hover:text-brand'" :aria-current="current(t.href) ? 'page' : undefined">{{ t.label }}</Link>
    </nav>
</template>
