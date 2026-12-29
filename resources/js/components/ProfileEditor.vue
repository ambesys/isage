<script setup>
// Frame of every Edit profile page.
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import ListPage from './ListPage.vue';
import ProfileMeter from './ProfileMeter.vue';

const props = defineProps({ tab: { type: String, required: true }, title: { type: String, default: null } });
const page = usePage();
const entries = computed(() => (page.props.profileNav ?? []).map((t) => ({ ...t, waiting: t.label === 'Verification' ? page.props.verificationWaiting : null })));
</script>

<template>
    <ListPage group="Edit profile" :entries="entries" :current="props.tab" :title="props.title">
        <template #actions>
            <div class="flex flex-wrap gap-3">
                <Link href="/app/profile/setup" class="btn-secondary">Step by step</Link>
                <a v-if="page.props.profileUrl" :href="page.props.profileUrl" class="btn-secondary">View profile</a>
            </div>
        </template>
        <template #side><ProfileMeter /></template>
        <slot />
        <template #aside><ProfileMeter class="lg:hidden" /><slot name="aside" /></template>
    </ListPage>
</template>
