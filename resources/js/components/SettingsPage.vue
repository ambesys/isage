<script setup>
// Frame of every Settings tab.
import AppLayout from '../layouts/AppLayout.vue';
import TabRow from './TabRow.vue';

const props = defineProps({ tab: { type: String, required: true }, title: { type: String, default: null } });
const tabs = [
    { label: 'Account', href: '/app/settings/account', full: true }, // asks for the password first, on a page outside the member area
    { label: 'Privacy', href: '/app/settings/privacy' },
    { label: 'Notifications', href: '/app/settings/notifications' },
    { label: 'Your data', href: '/app/settings/data' },
];
</script>

<template>
    <AppLayout :title="`${props.title ?? props.tab} · Settings`" heading="Settings">
        <template #tabs><TabRow label="Settings" :tabs="tabs" :current="props.tab" /></template>
        <h2 v-if="props.title" class="mb-4 text-2xl font-semibold">{{ props.title }}</h2>
        <slot />
        <template #aside><slot name="aside" /></template>
    </AppLayout>
</template>
