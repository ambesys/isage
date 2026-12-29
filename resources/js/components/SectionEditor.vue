<script setup>
// One list of profile entries, such as "Experience". The fields come from the server
// (Modules\Profiles\Support\ProfileSections). ?edit=<entry> or ?add=<section> opens its form.
import { ask } from '../ask.js';
import { computed, ref } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import Field from './Field.vue';
import OrgPicker from './OrgPicker.vue';
import { send, useUnsaved } from '../unsaved';

const props = defineProps({ section: { type: Object, required: true }, countries: { type: Object, default: () => ({}) }, startOpen: Boolean });
const noOrganization = () => ({ ulid: null, ror_id: null, name: '' });
const blank = () => Object.fromEntries(props.section.fields.map((f) => [f.name, f.type === 'checkbox' ? false : f.type === 'organization' ? noOrganization() : f.default ?? null]));
const editing = ref(null); // null = closed, 'new' or an entry
const form = useForm(blank());
const what = props.section.itemLabel.toLowerCase();

function open(id, data) { form.defaults(data); form.reset(); form.clearErrors(); editing.value = id; }
const openNew = (preset = {}) => open('new', { ...blank(), ...preset });
// Buttons for common choices that are not in the list yet, such as "Google Scholar".
const quick = computed(() => Object.entries(props.section.quick ?? {}).flatMap(([name, values]) => {
    const { options } = props.section.fields.find((f) => f.name === name);
    return values.filter((v) => !props.section.items.some((i) => i[name] === v)).map((v) => ({ label: options[v], preset: { [name]: v } }));
}));
const openEdit = (item) => open(item.ulid, Object.fromEntries(props.section.fields.map((f) => [f.name, item[f.name] ?? (f.type === 'organization' ? noOrganization() : null)])));
function close() { form.reset(); editing.value = null; }
function submit() {
    const base = `/app/profile/${props.section.key}`;
    const options = { onSuccess: () => (editing.value = null) };
    return editing.value === 'new' ? send(form, 'post', base, options) : send(form, 'put', `${base}/${editing.value}`, options);
}
async function remove(item) {
    if (await ask(`Remove “${item.summary.title}”?`, 'Remove', { danger: true })) form.delete(`/app/profile/${props.section.key}/${item.ulid}`, { preserveScroll: true });
}
const checked = computed(() => props.section.items.find((i) => i.ulid === editing.value)?.badges.length > 0);
const has = (name) => props.section.fields.some((f) => f.name === name);
const keeps = has('is_current') ? `The badge stays if you only add an end date${has('description') ? ' or change the description' : ''}.` : '';
const err = (name) => form.errors[name] ?? form.errors[`${name}.name`];
const contactType = { email: 'email', phone: 'tel' };
const inputType = (t) => ({ month: 'month', year: 'number', url: 'url' })[t] ?? 'text';
useUnsaved(() => editing.value !== null && form.isDirty && !form.processing, submit);

const asked = new URLSearchParams(usePage().url.split('?')[1]?.split('#')[0]);
const wanted = props.section.items.find((i) => i.ulid === asked.get('edit'));
if (wanted) openEdit(wanted);
else if (asked.get('add') === props.section.key || (props.startOpen && !props.section.items.length)) openNew();
</script>

<template>
    <section :id="section.key" class="card scroll-mt-24" :aria-labelledby="`h-${section.key}`">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 :id="`h-${section.key}`" class="text-xl font-semibold">{{ section.title }}</h2>
                <p class="mt-1 text-xs text-ink-subtle">Visible to: {{ section.visibility }} · <Link href="/app/profile/visibility" class="underline">Change<span class="sr-only"> who sees {{ section.title }}</span></Link></p>
            </div>
            <button v-if="!editing" type="button" class="btn-secondary" @click="openNew()">Add<span class="sr-only"> {{ what }}</span></button>
        </div>
        <p v-if="section.help" class="mt-3 max-w-reading text-sm text-ink-muted">{{ section.help }}</p>

        <div v-if="quick.length && !editing" class="mt-4 flex flex-wrap gap-2" role="group" :aria-label="`Add ${what}`">
            <button v-for="q in quick" :key="q.label" type="button" class="btn-secondary text-sm" @click="openNew(q.preset)"><span aria-hidden="true">+ </span><span class="sr-only">Add </span>{{ q.label }}</button>
        </div>

        <ul v-if="section.items.length" class="mt-4 divide-y divide-line border-t border-line">
            <li v-for="item in section.items" :key="item.ulid" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 py-4">
                <div class="min-w-0 flex-1 basis-60 break-words">
                    <p class="font-semibold">{{ item.summary.title }}</p>
                    <p v-if="item.summary.subtitle" class="text-sm text-ink-muted"><img v-if="item.summary.orcid?.authenticated" src="/images/orcid/ORCID-iD_icon-vector.svg" alt="ORCID iD" width="24" height="24" class="mr-1.5 inline-block size-6 align-middle">{{ item.summary.subtitle }}</p>
                    <p v-if="item.summary.meta" class="text-xs text-ink-subtle">{{ item.summary.meta }}</p>
                    <p v-for="b in item.badges" :key="b" class="mt-1 text-sm font-semibold text-ok">{{ b }}</p>
                    <p v-if="section.check && !item.badges.length" class="mt-1 text-sm"><Link :href="`/app/profile/verification/new?type=${section.check}&target=${item.ulid}`" class="text-brand underline">Ask for a check<span class="sr-only"> of {{ item.summary.title }}</span></Link></p>
                </div>
                <div class="flex shrink-0 gap-3 text-sm">
                    <button type="button" class="text-brand underline" @click="openEdit(item)">Edit<span class="sr-only"> {{ item.summary.title }}</span></button>
                    <button type="button" class="text-bad underline" @click="remove(item)">Remove<span class="sr-only"> {{ item.summary.title }}</span></button>
                </div>
            </li>
        </ul>
        <p v-else-if="!editing" class="mt-3 text-sm text-ink-muted">Nothing here yet.</p>

        <form v-if="editing" class="mt-4 max-w-form space-y-5 border-t border-line pt-5" @submit.prevent="submit">
            <h3 class="text-lg font-semibold">{{ editing === 'new' ? 'Add' : 'Edit' }} {{ what }}</h3>
            <template v-for="f in section.fields" :key="f.name">
                <OrgPicker v-if="f.type === 'organization'" v-model="form[f.name]" :label="f.label" :required="f.required" :error="err(f.name)" />
                <Field v-else-if="f.type === 'country'" v-model="form[f.name]" type="select" :label="f.label" :options="countries" :error="err(f.name)" />
                <Field v-else-if="f.type === 'select'" v-model="form[f.name]" type="select" :label="f.label" :options="f.options" :required="f.required" :error="err(f.name)" />
                <Field v-else-if="f.type === 'checkbox'" v-model="form[f.name]" type="checkbox" :label="f.label" />
                <Field v-else-if="f.type === 'textarea'" v-model="form[f.name]" type="textarea" :label="f.label" :maxlength="f.max" :error="err(f.name)" />
                <Field v-else-if="f.type === 'identifier'" v-model="form[f.name]" :label="f.label" :help="f.hints[form.type] ? `For example: ${f.hints[form.type]}` : null" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
                <Field v-else-if="f.type === 'contact'" v-model="form[f.name]" :type="contactType[form.type] ?? 'text'" :autocomplete="contactType[form.type] ?? null" :label="f.label" :help="f.hints[form.type] ? `For example: ${f.hints[form.type]}` : null" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
                <Field v-else v-model="form[f.name]" :type="inputType(f.type)" :label="f.label" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
            </template>
            <p v-if="checked" class="rounded-md border border-line bg-paper-alt p-3 text-sm">This entry was checked. If you change it, its badge ends and you can ask for a new check. {{ keeps }}</p>
            <p v-if="form.errors.entry" class="text-sm text-bad" role="alert">{{ form.errors.entry }}</p>
            <div class="flex gap-3">
                <button class="btn-primary" :disabled="form.processing">Save</button>
                <button type="button" class="btn-secondary" @click="close">Cancel</button>
            </div>
        </form>
    </section>
</template>
