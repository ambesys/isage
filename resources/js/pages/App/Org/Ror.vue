<script setup>
import { watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';

const props = defineProps({ workspace: Object, rorUpdate: Object, hasRor: Boolean });
const base = `/app/org/${props.workspace.ulid}`;
const all = () => (props.rorUpdate?.fields ?? []).map((f) => f.field);
const ror = useForm({ accept: all() });
watch(() => props.rorUpdate?.ulid, () => { ror.accept = all(); });
const decideRor = (accept) => ror.transform(() => ({ accept })).post(`${base}/ror-updates/${props.rorUpdate.ulid}`, { preserveScroll: true });
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="ROR updates">
        <section v-if="rorUpdate" class="form-card" aria-labelledby="ror-update">
            <h2 id="ror-update" class="text-xl font-semibold">New details from ROR</h2>
            <p class="mt-2 text-sm text-ink-muted">Choose what to use. Anything you leave unticked stays as it is.</p>
            <ul class="mt-4 divide-y divide-line">
                <li v-for="f in rorUpdate.fields" :key="f.field" class="py-3">
                    <label class="flex items-start gap-3 text-sm">
                        <input v-model="ror.accept" type="checkbox" :value="f.field" class="mt-1" />
                        <span class="min-w-0 break-words"><span class="font-semibold">{{ f.label }}</span><br />Now: {{ f.from || 'empty' }}<br />ROR: {{ f.to }}</span>
                    </label>
                </li>
            </ul>
            <p v-if="ror.errors.proposal" class="mt-2 text-sm text-bad">{{ ror.errors.proposal }}</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <button type="button" class="btn-primary" :disabled="ror.processing || !ror.accept.length" @click="decideRor(ror.accept)">Use the ticked details</button>
                <button type="button" class="btn-secondary" :disabled="ror.processing" @click="decideRor([])">Keep everything as it is</button>
            </div>
        </section>
        <EmptyState v-else-if="hasRor" art="check" text="Nothing new. When ROR changes the details of this organization, you can compare and choose here." />
        <EmptyState v-else text="This organization has no ROR ID on its page yet."><Link :href="`${base}/edit#identifiers`" class="btn-secondary">Add a ROR ID</Link></EmptyState>
        <template #aside>
            <InfoCard title="What is ROR?"><p>A free public registry of research organizations. We compare its details with yours once a month.</p><p><a href="https://ror.org/" class="text-brand underline">ror.org</a></p></InfoCard>
            <InfoCard title="Nothing changes by itself"><p>Only you decide which details are used on this page.</p></InfoCard>
        </template>
    </OrgWorkspace>
</template>
