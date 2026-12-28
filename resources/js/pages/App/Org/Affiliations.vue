<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';

const props = defineProps({ organization: Object, pending: Array, my_name: String, shown_as: String });
const shownAs = ref(props.shown_as);
const act = (org, c, a) => router.post(`/app/org/${org.ulid}/affiliations/${c.ulid}/${a}`, { shown_as: shownAs.value }, { preserveScroll: true });
</script>

<template>
    <AppLayout :title="`${organization.name}: affiliation confirmations`">
        <fieldset v-if="pending.length" class="card mb-4 space-y-2 text-sm">
            <legend class="float-left mb-2 w-full font-semibold">What the member sees with your decision</legend>
            <label class="clear-both flex items-center gap-2"><input v-model="shownAs" type="radio" value="name" /> My name ({{ my_name }})</label>
            <label class="flex items-center gap-2"><input v-model="shownAs" type="radio" value="role" /> Only my role: Organization administrator</label>
            <p class="text-ink-muted">The public sees only the organization's name. Our staff can always see who decided.</p>
        </fieldset>
        <ul class="space-y-3">
            <li v-for="c in pending" :key="c.ulid" class="card flex flex-wrap items-center justify-between gap-3">
                <div><p class="font-semibold">{{ c.member }}</p><p class="text-sm text-ink-muted">{{ c.summary }}</p><p class="text-xs text-ink-subtle">Requested {{ c.requested_at }}</p></div>
                <p v-if="c.is_self" class="text-sm text-warn">Your own request: another representative must decide.</p>
                <div v-else class="flex gap-2"><button type="button" class="btn-primary" @click="act(organization, c, 'confirm')">Confirm</button><button type="button" class="btn-secondary" @click="act(organization, c, 'decline')">Decline</button></div>
            </li>
        </ul>
        <EmptyState v-if="!pending.length" art="check" text="No pending requests. When a member asks you to confirm an affiliation, it appears here." />
        <template #aside>
            <InfoCard title="What to check"><p>Confirm only what your records show. You never see members' documents.</p></InfoCard>
            <InfoCard title="If you decline"><p>The member can dispute it. Our staff then check and decide, and we tell you the result.</p></InfoCard>
        </template>
    </AppLayout>
</template>
