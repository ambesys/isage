<script setup>
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const items = [
    { label: 'Privacy', href: '/app/settings/privacy' },
    { label: 'Security', href: '/app/settings/security', full: true }, // may redirect to password confirmation (Blade)
    { label: 'Notification settings', href: '/app/settings/notifications' },
    { label: 'Connections', href: '/app/network/connections' },
    { label: 'Following', href: '/app/network/following' },
    { label: 'Blocked members', href: '/app/network/blocked' },
    { label: 'Your data', href: '/app/settings/data' },
];
</script>

<template>
    <nav class="card" aria-labelledby="settings-menu">
        <h2 id="settings-menu" class="eyebrow">Settings</h2>
        <ul class="mt-2 text-sm">
            <li v-for="i in items" :key="i.href">
                <component :is="i.full ? 'a' : Link" :href="i.href" class="block py-1.5 hover:underline" :class="page.url.startsWith(i.href) ? 'font-semibold text-brand' : ''" :aria-current="page.url.startsWith(i.href) ? 'page' : undefined">{{ i.label }}</component>
            </li>
        </ul>
    </nav>
</template>
