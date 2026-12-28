<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import TabRow from './TabRow.vue';

const page = usePage();
const tabs = [
    { label: 'Connections', href: '/app/network/connections' },
    { label: 'Following', href: '/app/network/following' },
    { label: 'Collaborations', href: '/app/network/collaborations' },
];
const current = computed(() => tabs.find((t) => `${page.url.split(/[?#]/)[0]}/`.startsWith(`${t.href}/`))?.label ?? '');
</script>

<template>
    <TabRow label="My network" :tabs="tabs" :current="current" />
</template>
