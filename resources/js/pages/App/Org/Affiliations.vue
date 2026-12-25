<script setup>
import { router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';

defineProps({ organization: Object, pending: Array });
const act = (org, c, a) => router.post(`/app/org/${org.ulid}/affiliations/${c.ulid}/${a}`, {}, { preserveScroll: true });
</script>

<template>
    <AppLayout :title="`${organization.name}: affiliation confirmations`">
        <ul class="space-y-3">
            <li v-for="c in pending" :key="c.ulid" class="card flex flex-wrap items-center justify-between gap-3">
                <div><p class="font-semibold">{{ c.member }}</p><p class="text-sm text-ink-muted">{{ c.summary }}</p><p class="text-xs text-ink-subtle">Requested {{ c.requested_at }}</p></div>
                <p v-if="c.is_self" class="text-sm text-warn">Your own request: another representative must decide.</p>
                <div v-else class="flex gap-2"><button type="button" class="btn-primary" @click="act(organization, c, 'confirm')">Confirm</button><button type="button" class="btn-secondary" @click="act(organization, c, 'decline')">Decline</button></div>
            </li>
        </ul>
        <EmptyState v-if="!pending.length" art="check" text="No pending requests. When a member asks you to confirm an affiliation, it appears here." />
        <template #aside>
            <InfoCard title="What to check"><p>Confirm only what your records show. If you decline, the member can ask our staff to review documents instead. You never see members' documents.</p></InfoCard>
        </template>
    </AppLayout>
</template>
