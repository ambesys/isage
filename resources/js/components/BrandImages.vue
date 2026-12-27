<script setup>
// Admin → Settings & branding: every brand image, with a preview before saving.
import { onBeforeUnmount, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { makeVersions } from '../lib/logoVersions';

defineProps({ assets: Object, uploaded: Array });
const rows = [
    { kind: 'logo_light', label: 'Logo symbol', hint: 'SVG is best, or a PNG with a transparent background. The symbol only: the platform name is shown beside it. The three versions below are made from it.' },
    { kind: 'logo_dark', label: 'White symbol', hint: 'For the top bar and footer. SVG or PNG.', dark: true },
    { kind: 'favicon', label: 'Browser tab icon', hint: 'Square. SVG or PNG.' },
    { kind: 'mark', label: 'App and e-mail icon', hint: 'Square PNG, at least 180 × 180 px, without transparent areas.' },
    { kind: 'og_default', label: 'Social sharing image', hint: 'PNG or JPEG, 1200 × 630 px, shown when a page is shared.' },
    { kind: 'certificate_seal', label: 'Certificate seal', hint: 'SVG with text converted to outlines, or a PNG at least 900 px wide.' },
];
const accept = (kind) => (['mark', 'og_default'].includes(kind) ? '' : '.svg,') + 'image/png,image/jpeg,image/webp';
const form = useForm({ kind: null, file: null, versions: {} });
const previews = ref({});
const note = ref('');
const problem = ref('');

function clear() {
    Object.values(previews.value).forEach((url) => URL.revokeObjectURL(url));
    previews.value = {};
    note.value = problem.value = '';
    form.reset();
    form.clearErrors();
}
onBeforeUnmount(clear);

async function choose(kind, event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (!file) return;
    clear();
    try {
        let versions = {};
        if (kind === 'logo_light') {
            const made = await makeVersions(file);
            versions = made.versions;
            if (made.hasBackground) note.value = 'This logo has its own background, so a white version could not be made. The top bar will show it on a light tile until you upload a white symbol.';
        }
        Object.assign(form, { kind, file, versions });
        previews.value = Object.fromEntries(Object.entries({ [kind]: file, ...versions }).map(([k, f]) => [k, URL.createObjectURL(f)]));
    } catch (error) {
        problem.value = error.message;
    }
}
const save = () => form.post('/admin/settings/assets', { forceFormData: true, preserveScroll: true, onSuccess: clear });
const remove = (kind) => form.delete(`/admin/settings/assets/${kind}`, { preserveScroll: true });
</script>

<template>
    <section class="form-card mt-6" aria-labelledby="brand-images">
        <h2 id="brand-images" class="text-xl font-semibold">Brand images</h2>
        <ul class="mt-2 divide-y divide-line">
            <li v-for="row in rows" :key="row.kind" class="flex flex-wrap items-center gap-4 py-4">
                <span class="flex h-20 w-28 shrink-0 items-center justify-center rounded border border-line p-2" :class="row.dark ? 'bg-brand' : 'bg-paper'">
                    <img v-if="previews[row.kind] ?? assets[row.kind]" :src="previews[row.kind] ?? assets[row.kind]" alt="" class="max-h-full max-w-full" />
                    <span v-else class="text-center text-xs" :class="row.dark ? 'text-white' : 'text-ink-subtle'">Not set</span>
                </span>
                <span class="min-w-48 flex-1 text-sm">
                    <span class="font-semibold">{{ row.label }}</span>
                    <span class="block text-xs text-ink-subtle">{{ previews[row.kind] ? 'New, not saved yet' : uploaded.includes(row.kind) ? 'Uploaded' : assets[row.kind] ? 'Built in' : 'Upload one to use it' }}</span>
                    <span class="mt-1 block text-xs text-ink-subtle">{{ row.hint }}</span>
                </span>
                <span class="flex items-center gap-3">
                    <label class="btn-secondary cursor-pointer focus-within:outline-2 focus-within:outline-offset-2">Choose<input type="file" :accept="accept(row.kind)" :aria-label="`Choose a file: ${row.label}`" class="sr-only" @change="choose(row.kind, $event)" /></label>
                    <button v-if="uploaded.includes(row.kind)" type="button" class="text-sm text-bad underline" :aria-label="`Remove: ${row.label}`" @click="remove(row.kind)">Remove</button>
                </span>
            </li>
        </ul>
        <p v-if="note" class="mt-3 text-sm" role="status">{{ note }}</p>
        <p v-if="problem" class="mt-3 text-sm text-bad" role="alert">{{ problem }}</p>
        <p v-for="(error, key) in form.errors" :key="key" class="mt-3 text-sm text-bad" role="alert">{{ error }}</p>
        <div v-if="form.file" class="mt-4 flex items-center gap-3">
            <button type="button" class="btn-primary" :disabled="form.processing" @click="save">Save new image</button>
            <button type="button" class="text-sm underline" @click="clear">Cancel</button>
        </div>
    </section>
</template>
