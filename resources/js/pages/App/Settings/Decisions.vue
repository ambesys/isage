<script setup>
import { reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import SettingsPage from '../../../components/SettingsPage.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import InfoCard from '../../../components/InfoCard.vue';

defineProps({ decisions: Array });
const page = usePage();
const text = reactive({});
const state = reactive({ busy: null, failed: null });
const results = { open: 'We are looking at your appeal.', accepted: 'We accepted your appeal.', rejected: 'We did not accept your appeal. The decision stays.' };

const send = (id) => router.post(`/app/decisions/${id}/appeal`, { statement: text[id] ?? '' }, {
    preserveScroll: true,
    onStart: () => { state.busy = id; },
    onSuccess: () => { state.failed = null; },
    onError: () => { state.failed = id; },
    onFinish: () => { state.busy = null; },
});
</script>

<template>
    <SettingsPage tab="Account" title="Decisions about your account">
        <ul v-if="decisions.length" class="space-y-6">
            <li v-for="d in decisions" :key="d.id" class="card break-words">
                <p class="eyebrow">{{ d.on }}</p>
                <h3 class="mt-1 text-xl font-semibold">{{ d.outcome }}</h3>
                <p v-if="d.lifted" class="mt-1 text-sm font-semibold text-ok">Taken back on {{ d.lifted }}. It no longer applies.</p>
                <p class="mt-3 text-sm"><strong>Reason:</strong> {{ d.reason }}</p>
                <p class="mt-1 max-w-reading whitespace-pre-line text-sm text-ink-muted">{{ d.note }}</p>
                <div v-if="d.appeal" class="mt-5 border-t border-line pt-4 text-sm">
                    <h4 class="font-semibold">Your appeal</h4>
                    <p class="mt-1 max-w-reading whitespace-pre-line text-ink-muted">{{ d.appeal.statement }}</p>
                    <p class="mt-3 font-semibold">{{ results[d.appeal.status] }}</p>
                    <p v-if="d.appeal.note" class="mt-1 max-w-reading whitespace-pre-line text-ink-muted">{{ d.appeal.note }}</p>
                </div>
                <form v-else-if="d.can_appeal" class="mt-5 max-w-reading space-y-3 border-t border-line pt-4" @submit.prevent="send(d.id)">
                    <Field v-model="text[d.id]" type="textarea" label="Why is this decision wrong?" required :maxlength="3000" :error="state.failed === d.id ? page.props.errors?.statement : null" help="You can appeal once, so include everything we should know." />
                    <button class="btn-primary" :disabled="state.busy !== null">Send appeal</button>
                </form>
            </li>
        </ul>
        <EmptyState v-else text="Our staff have not made any decisions about your account." />
        <template #aside>
            <InfoCard title="How appeals work"><p>You can appeal each decision once. A different staff member decides whenever we have one available. The decision applies until then.</p></InfoCard>
            <InfoCard title="Our rules"><p>Decisions follow our <a href="/community-guidelines" class="text-brand underline">community guidelines</a>.</p></InfoCard>
        </template>
    </SettingsPage>
</template>
