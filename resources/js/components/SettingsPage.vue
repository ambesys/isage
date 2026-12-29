<script setup>
// Frame of every Settings tab.
import ListPage from './ListPage.vue';

const props = defineProps({ tab: { type: String, required: true }, title: { type: String, default: null } });
const tabs = [
    { label: 'Account', href: '/app/settings/account', full: true }, // asks for the password first, on a page outside the member area
    { label: 'Privacy', href: '/app/settings/privacy' },
    { label: 'Notifications', href: '/app/settings/notifications' },
    { label: 'Your data', href: '/app/settings/data' },
];
</script>

<template>
    <ListPage group="Settings" :entries="tabs" :current="props.tab" :title="props.title">
        <slot />
        <template v-if="$slots.aside" #aside><slot name="aside" /></template>
    </ListPage>
</template>
