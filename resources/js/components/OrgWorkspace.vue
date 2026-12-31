<script setup>
// Frame of every page of an organization's workspace. The server decides which tabs this role gets.
import Breadcrumbs from './Breadcrumbs.vue';
import ListPage from './ListPage.vue';

const props = defineProps({ workspace: { type: Object, required: true }, tab: { type: String, required: true } });
</script>

<template>
    <ListPage group="Organization" :entries="props.workspace.tabs" :current="props.tab" :heading="props.workspace.name" :subtitle="props.workspace.about">
        <template #trail><Breadcrumbs :trail="[{ label: 'Dashboard', href: '/app' }, { label: 'Organizations I manage', href: '/app/organizations' }, { label: props.workspace.name }]" /></template>
        <template #actions><a v-if="props.workspace.public_url" :href="props.workspace.public_url" class="btn-secondary">View public page</a></template>
        <slot />
        <template v-if="$slots.aside" #aside><slot name="aside" /></template>
    </ListPage>
</template>
