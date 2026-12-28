<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';

const props = defineProps({ workspace: Object, pending: Array, decided: Array, my_name: String, shown_as: String });
const shownAs = ref(props.shown_as);
const act = (c, a) => router.post(`/app/org/${props.workspace.ulid}/affiliations/${c.ulid}/${a}`, { shown_as: shownAs.value }, { preserveScroll: true });
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="Affiliation requests">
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
                <div v-else class="flex gap-2"><button type="button" class="btn-primary" @click="act(c, 'confirm')">Confirm</button><button type="button" class="btn-secondary" @click="act(c, 'decline')">Decline</button></div>
            </li>
        </ul>
        <EmptyState v-if="!pending.length" art="check" text="No pending requests. When a member asks you to confirm an affiliation, it appears here." />
        <section v-if="decided.length" class="card mt-6" aria-labelledby="decided-h">
            <h2 id="decided-h" class="text-xl font-semibold">Earlier decisions</h2>
            <ul class="mt-2 divide-y divide-line text-sm">
                <li v-for="d in decided" :key="d.id" class="flex flex-wrap justify-between gap-x-4 gap-y-1 py-3">
                    <div class="min-w-0"><p class="font-semibold">{{ d.member }}</p><p class="text-ink-muted">{{ d.summary }}</p></div>
                    <div class="sm:text-right"><p :class="d.decision === 'Confirmed' ? 'text-ok' : 'text-bad'">{{ d.decision }} {{ d.at }}{{ d.by_me ? ' by you' : '' }}</p><p v-if="d.now" class="text-ink-muted">{{ d.now }}</p></div>
                </li>
            </ul>
        </section>
        <template #aside>
            <InfoCard title="What to check"><p>Confirm only what your records show. You never see members' documents.</p></InfoCard>
            <InfoCard title="If you decline"><p>The member can dispute it. Our staff then check and decide, and we tell you the result.</p></InfoCard>
        </template>
    </OrgWorkspace>
</template>
