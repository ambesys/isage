<script setup>
// Frame of a group of pages that belong together, such as Settings: the list on the left (tabs on phones), the page on the right.
import AppLayout from '../layouts/AppLayout.vue';
import SideNav from './SideNav.vue';
import TabRow from './TabRow.vue';

// entries: see SideNav
const props = defineProps({
    group: { type: String, required: true }, entries: { type: Array, required: true }, current: { type: String, required: true },
    heading: { type: String, default: null }, subtitle: { type: String, default: null }, title: { type: String, default: null },
});
</script>

<template>
    <AppLayout :title="`${props.title ?? props.current} · ${props.heading ?? props.group}`" :heading="props.heading ?? props.group" :subtitle="props.subtitle">
        <template v-if="$slots.trail" #trail><slot name="trail" /></template>
        <template #actions><slot name="actions" /></template>
        <template #tabs><TabRow class="lg:hidden" :label="props.group" :tabs="props.entries" :current="props.current" /></template>
        <template #side><SideNav :label="props.group" :entries="props.entries" :current="props.current" /><slot name="side" /></template>
        <h2 v-if="props.title" class="mb-4 text-2xl font-semibold">{{ props.title }}</h2>
        <slot />
        <div v-if="$slots.aside" class="mt-6 space-y-5"><slot name="aside" /></div>
    </AppLayout>
</template>
