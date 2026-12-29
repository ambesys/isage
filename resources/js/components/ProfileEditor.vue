<script setup>
// Frame of every Edit profile page: the list of parts on the left (tabs on phones), the forms on the right.
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';
import ProfileMeter from './ProfileMeter.vue';
import SideNav from './SideNav.vue';
import TabRow from './TabRow.vue';

const props = defineProps({ tab: { type: String, required: true }, title: { type: String, default: null } });
const page = usePage();
const tabs = computed(() => (page.props.profileNav ?? []).map((t) => ({ ...t, waiting: t.label === 'Verification' ? page.props.verificationWaiting : null })));
</script>

<template>
    <AppLayout :title="props.title ?? `${props.tab} · Edit profile`" heading="Edit profile">
        <template #actions>
            <div class="flex flex-wrap gap-3">
                <Link href="/app/profile/setup" class="btn-secondary">Step by step</Link>
                <a v-if="page.props.profileUrl" :href="page.props.profileUrl" class="btn-secondary">View profile</a>
            </div>
        </template>
        <template #tabs><TabRow class="lg:hidden" label="Edit profile" :tabs="tabs" :current="props.tab" /></template>
        <template #side><SideNav label="Edit profile" :entries="tabs" :current="props.tab" /><ProfileMeter /></template>
        <h2 v-if="props.title" class="mb-4 text-2xl font-semibold">{{ props.title }}</h2>
        <slot />
        <div class="mt-6 space-y-5"><ProfileMeter class="lg:hidden" /><slot name="aside" /></div>
    </AppLayout>
</template>
