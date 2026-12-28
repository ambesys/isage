<script setup>
import { ask } from '../../../ask.js';
import { computed, useId, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    slug: String, title: String, url: String, fields: Array, content: Object, draft: Object, note: String,
    legal: Boolean, policy: Boolean, legalDraft: Boolean, required: Array, placeholders: Object, blocks: Object, history: Array,
});
const base = computed(() => `/admin/pages/${props.slug}`);
const start = () => ({ ...props.content, note: props.note ?? '', legal_draft: props.legalDraft, revision: props.draft?.revision ?? 0 });
const form = useForm(start());
const id = useId();
// After saving, publishing or restoring, the form continues from what the server stored.
watch(() => [props.draft?.revision, props.history.length], () => { form.defaults(start()); form.reset(); form.clearErrors(); });

const save = () => form.put(base.value, { preserveScroll: true });
const publish = async () => {
    const extra = props.policy ? ' New members will accept this version. Existing members are not told automatically.' : '';
    if (await ask(`Publish this draft?\nVisitors see it at once.${extra}`, 'Publish')) router.post(`${base.value}/publish`, { revision: props.draft.revision }, { preserveScroll: true, onError: (e) => form.setError(e) });
};
const discard = async () => (await ask('Delete this draft?\nThe published text stays as it is.', 'Delete draft', { danger: true })) && router.delete(base.value, { preserveScroll: true });
const restore = async (version) => {
    if (!(props.draft || form.isDirty) || await ask('Replace your current draft?\nThe text you are editing now is lost.', 'Replace draft', { danger: true })) router.post(`${base.value}/restore/${version}`, {}, { preserveScroll: true, onError: (e) => form.setError(e) });
};
const messages = (key) => [form.errors[key]].flat().filter(Boolean);
</script>

<template>
    <AdminLayout :title="title">
        <p class="mb-4 flex flex-wrap gap-x-4 text-sm"><Link href="/admin/pages" class="underline">All pages</Link><a :href="url" target="_blank" rel="noopener" class="underline">View the published page</a></p>
        <div class="grid gap-6 xl:grid-cols-[2fr_1fr] xl:items-start">
            <form class="card min-w-0 space-y-5" @submit.prevent="save">
                <p class="text-sm" role="status">
                    <template v-if="form.isDirty"><strong>You have changes that are not saved.</strong></template>
                    <template v-else-if="draft"><strong>Draft</strong>, saved {{ draft.saved }}. Visitors still see the published text.</template>
                    <template v-else>This is the published text. Your changes become a draft first.</template>
                </p>
                <p v-if="form.errors.revision" role="alert" class="rounded-md border border-bad px-3 py-2 text-sm text-bad">{{ form.errors.revision }}</p>
                <div v-for="f in fields" :key="f.key" class="space-y-1">
                    <label :for="`${id}-${f.key}`" class="block text-sm font-medium">{{ f.label }}</label>
                    <textarea v-if="f.long" :id="`${id}-${f.key}`" v-model="form[f.key]" :rows="f.rows ?? 4" :maxlength="f.max" :aria-invalid="!!form.errors[f.key]" :aria-describedby="form.errors[f.key] ? `${id}-${f.key}-e` : undefined"
                        class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm leading-relaxed" :class="f.key === 'body' ? 'font-mono' : ''" />
                    <input v-else :id="`${id}-${f.key}`" v-model="form[f.key]" type="text" :maxlength="f.max" :aria-invalid="!!form.errors[f.key]" class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm" />
                    <ul v-if="form.errors[f.key]" :id="`${id}-${f.key}-e`" class="text-sm text-bad"><li v-for="m in messages(f.key)" :key="m">{{ m }}</li></ul>
                </div>
                <Field v-if="legal" v-model="form.legal_draft" type="checkbox" label="Show the note “Draft pending legal review” on the page" />
                <Field v-model="form.note" label="What changed? (for the history, staff only)" :maxlength="300" :error="form.errors.note" />
                <div class="flex flex-wrap gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-primary" :disabled="form.processing || !form.isDirty">Save draft</button>
                    <template v-if="draft && !form.isDirty">
                        <a :href="`${base}/preview`" target="_blank" rel="noopener" class="btn-secondary">Preview draft</a>
                        <button type="button" class="btn-secondary" @click="publish">Publish</button>
                        <button type="button" class="btn-secondary" @click="discard">Delete draft</button>
                    </template>
                </div>
            </form>
            <div class="space-y-6">
                <section class="card text-sm">
                    <h2 class="text-lg font-semibold">Writing help</h2>
                    <dl v-if="slug !== 'home'" class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                        <dt class="font-mono">## Heading</dt><dd>Section heading (### is smaller)</dd>
                        <dt class="font-mono">- Item</dt><dd>List</dd>
                        <dt class="font-mono">**bold**</dt><dd><strong>bold</strong></dd>
                        <dt class="font-mono">[text](/contact)</dt><dd>Link</dd>
                        <dt>Empty line</dt><dd>New paragraph</dd>
                    </dl>
                    <h3 class="mt-4 font-semibold">Placeholders</h3>
                    <p class="text-ink-muted">Filled in automatically, so they always match the settings.</p>
                    <dl class="mt-2 space-y-1.5">
                        <div v-for="(meaning, name) in placeholders" :key="name"><dt class="inline font-mono">{{ `{${name}\}` }}</dt><dd class="ml-2 inline text-ink-muted">{{ meaning }}<strong v-if="required.includes(name)" class="text-ink"> (must stay on this page)</strong></dd></div>
                    </dl>
                    <template v-if="Object.keys(blocks).length">
                        <h3 class="mt-4 font-semibold">Pictures, each on a line of its own</h3>
                        <dl class="mt-2 space-y-1.5"><div v-for="(meaning, name) in blocks" :key="name"><dt class="inline font-mono">{{ `{${name}\}` }}</dt><dd class="ml-2 inline text-ink-muted">{{ meaning }}</dd></div></dl>
                    </template>
                    <p v-if="slug === 'home'" class="mt-4 text-ink-muted">The tagline and description are in Settings &amp; branding. The sentence about what membership does not mean cannot be changed.</p>
                </section>
                <section class="card text-sm">
                    <h2 class="text-lg font-semibold">History</h2>
                    <ul class="mt-3 divide-y divide-line">
                        <li v-for="h in history" :key="h.version" class="py-3 first:pt-0">
                            <p class="font-semibold">Version {{ h.version }}</p>
                            <p class="text-ink-muted">{{ h.at }}, {{ h.by }}</p>
                            <p v-if="h.note" class="break-words">{{ h.note }}</p>
                            <p class="mt-1 flex gap-4"><a :href="`${base}/preview?version=${h.version}`" target="_blank" rel="noopener" class="underline">View</a><button type="button" class="underline" @click="restore(h.version)">Copy to draft</button></p>
                        </li>
                        <li class="py-3 last:pb-0"><p class="font-semibold">Built-in text</p><button type="button" class="mt-1 underline" @click="restore(0)">Copy to draft</button></li>
                    </ul>
                </section>
            </div>
        </div>
    </AdminLayout>
</template>
