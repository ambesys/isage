<script setup>
// Generic editor for repeatable profile sections. The field schema comes from
// the server (Modules\Profiles\Support\ProfileSections), so every section uses
// the same validated, ownership-checked endpoints.
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import OrgPicker from '../../../components/OrgPicker.vue';

const props = defineProps({ section: Object, items: Array, countries: Object, orcid: Object });
const disconnect = (keep) => router.delete('/app/orcid', { data: { keep }, preserveScroll: true });

const blank = () => Object.fromEntries(props.section.fields.map((f) => [
    f.name, f.type === 'checkbox' ? false : f.type === 'organization' ? { ulid: null, ror_id: null, name: '' } : f.default ?? null,
]));
const editing = ref(null); // null = closed, 'new' or an item ulid
const form = useForm(blank());

function openNew() { form.defaults(blank()); form.reset(); form.clearErrors(); editing.value = 'new'; }
function openEdit(item) {
    const data = Object.fromEntries(props.section.fields.map((f) => [f.name, item[f.name] ?? (f.type === 'organization' ? { ulid: null, ror_id: null, name: '' } : null)]));
    form.defaults(data); form.reset(); form.clearErrors(); editing.value = item.ulid;
}
function submit() {
    const base = `/app/profile/${props.section.key}`;
    const opts = { preserveScroll: true, onSuccess: () => (editing.value = null) };
    editing.value === 'new' ? form.post(base, opts) : form.put(`${base}/${editing.value}`, opts);
}
function remove(item) {
    if (confirm(`Remove “${item.summary.title}”?`)) form.delete(`/app/profile/${props.section.key}/${item.ulid}`, { preserveScroll: true });
}
const err = (name) => form.errors[name] ?? form.errors[`${name}.name`];
const inputType = (t) => ({ month: 'month', year: 'number', url: 'url' })[t] ?? 'text';
</script>

<template>
    <AppLayout :title="section.title">
        <p class="mb-4 text-sm"><Link href="/app/profile" class="text-brand underline">← Back to profile</Link></p>

        <ul v-if="items.length" class="mb-6 divide-y divide-line rounded-[var(--radius-card)] border border-line bg-paper">
            <li v-for="item in items" :key="item.ulid" class="flex items-start justify-between gap-4 p-4">
                <div class="min-w-0">
                    <p class="font-semibold">{{ item.summary.title }}</p>
                    <p v-if="item.summary.subtitle" class="break-words text-sm text-ink-muted"><img v-if="item.summary.orcid?.authenticated" src="/images/orcid/ORCID-iD_icon-vector.svg" alt="ORCID iD" width="24" height="24" class="mr-1.5 inline-block size-6 align-middle">{{ item.summary.subtitle }}</p>
                    <p v-if="item.summary.meta" class="text-xs text-ink-subtle">{{ item.summary.meta }}</p>
                </div>
                <div class="flex shrink-0 gap-3 text-sm">
                    <button type="button" class="text-brand underline" @click="openEdit(item)">Edit</button>
                    <button type="button" class="text-bad underline" @click="remove(item)">Remove</button>
                </div>
            </li>
        </ul>
        <EmptyState v-else-if="!editing" text="Nothing here yet.">
            <button type="button" class="btn-primary" @click="openNew">Add {{ section.itemLabel.toLowerCase() }}</button>
        </EmptyState>

        <button v-if="!editing && items.length" type="button" class="btn-primary" @click="openNew">Add {{ section.itemLabel.toLowerCase() }}</button>

        <form v-if="editing" class="form-card space-y-5" @submit.prevent="submit">
            <h2 class="text-xl font-semibold">{{ editing === 'new' ? `Add ${section.itemLabel.toLowerCase()}` : `Edit ${section.itemLabel.toLowerCase()}` }}</h2>
            <template v-for="f in section.fields" :key="f.name">
                <OrgPicker v-if="f.type === 'organization'" v-model="form[f.name]" :label="f.label" :required="f.required" :error="err(f.name)" />
                <Field v-else-if="f.type === 'country'" v-model="form[f.name]" type="select" :label="f.label" :options="countries" :error="err(f.name)" />
                <Field v-else-if="f.type === 'select'" v-model="form[f.name]" type="select" :label="f.label" :options="f.options" :required="f.required" :error="err(f.name)" />
                <Field v-else-if="f.type === 'checkbox'" v-model="form[f.name]" type="checkbox" :label="f.label" />
                <Field v-else-if="f.type === 'textarea'" v-model="form[f.name]" type="textarea" :label="f.label" :maxlength="f.max" :error="err(f.name)" />
                <Field v-else-if="f.type === 'identifier'" v-model="form[f.name]" :label="f.label" :help="f.hints[form.type] ? `For example: ${f.hints[form.type]}` : null" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
                <Field v-else v-model="form[f.name]" :type="inputType(f.type)" :label="f.label" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
            </template>
            <div class="flex gap-3">
                <button class="btn-primary" :disabled="form.processing">Save</button>
                <button type="button" class="btn-secondary" @click="editing = null">Cancel</button>
            </div>
        </form>
        <template #aside>
            <InfoCard v-if="orcid?.connected" title="ORCID is connected">
                <p>You signed in at ORCID and proved that <span class="font-mono">{{ orcid.connected }}</span> is yours. If you change it in the list, the proof ends.</p>
                <p class="flex flex-wrap gap-x-4 gap-y-1"><button type="button" class="text-brand underline" @click="disconnect(true)">Disconnect, keep the iD</button><button type="button" class="text-bad underline" @click="disconnect(false)">Disconnect and remove it</button></p>
            </InfoCard>
            <InfoCard v-else-if="orcid?.available" title="Connect your ORCID iD">
                <p>Sign in at ORCID to prove that an iD is yours. It replaces an iD that you typed, and your profile shows it as authenticated. We keep only the iD. We cannot read or change your ORCID record.</p>
                <p><button type="button" class="btn-secondary" @click="router.post('/app/orcid/connect')">Connect ORCID</button></p>
            </InfoCard>
            <InfoCard v-if="section.help" title="About this section"><p>{{ section.help }}</p></InfoCard>
            <InfoCard title="Who sees this"><p><strong class="text-ink">{{ section.visibility }}</strong> · <a href="/app/profile#h-sections" class="text-brand underline">Change</a></p></InfoCard>
            <InfoCard v-if="section.verifiable" title="Getting it verified">
                <p>Entries are marked "Self-reported" until one is checked. Once saved, you can <Link href="/app/verification/new" class="text-brand underline">ask us to verify it</Link>.</p>
            </InfoCard>
        </template>
    </AppLayout>
</template>
