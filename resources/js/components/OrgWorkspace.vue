<script setup>
// Frame of every page of an organization's workspace. The server decides which tabs this role gets.
import AppLayout from '../layouts/AppLayout.vue';
import Breadcrumbs from './Breadcrumbs.vue';
import TabRow from './TabRow.vue';

const props = defineProps({ workspace: { type: Object, required: true }, tab: { type: String, required: true } });
</script>

<template>
    <AppLayout :title="`${props.tab} · ${props.workspace.name}`" :heading="props.workspace.name" :subtitle="props.workspace.about">
        <template #trail><Breadcrumbs :trail="[{ label: 'Dashboard', href: '/app' }, { label: 'My organizations', href: '/app/organizations' }, { label: props.workspace.name }]" /></template>
        <template #actions><a v-if="props.workspace.public_url" :href="props.workspace.public_url" class="btn-secondary">View public page</a></template>
        <template #tabs><TabRow label="Organization" :tabs="props.workspace.tabs" :current="props.tab" /></template>
        <slot />
        <template #aside><slot name="aside" /></template>
    </AppLayout>
</template>
