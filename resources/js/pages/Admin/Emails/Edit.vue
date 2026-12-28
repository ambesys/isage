<script setup>
import { ask } from '../../../ask.js';
import { onMounted, ref, useId } from 'vue';
import { Link, router, useForm, useHttp } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';

const props = defineProps({ type: String, label: String, required: Boolean, template: Object, changed: Boolean, placeholders: Object });
const base = `/admin/emails/${props.type}`;
const form = useForm({ ...props.template });
const http = useHttp({ subject: '', body: '' });
const id = useId();
const shown = ref(null);
const failed = ref(false);

async function preview() {
    Object.assign(http, { subject: form.subject, body: form.body });
    form.clearErrors();
    failed.value = false;
    try {
        shown.value = await http.post(`${base}/preview`);
    } catch {
        if (http.hasErrors) form.setError({ ...http.errors });
        else failed.value = true;
    }
}
const reset = async () => (await ask('Use the built-in text again?\nYour text is deleted.', 'Use built-in text', { danger: true })) && router.delete(base, {
    preserveScroll: true,
    onSuccess: () => { form.defaults({ ...props.template }); form.reset(); preview(); },
});
const messages = (key) => [form.errors[key]].flat().filter(Boolean);
onMounted(preview);
</script>

<template>
    <AdminLayout :title="label">
        <p class="mb-4 text-sm"><Link href="/admin/emails" class="underline">All e-mails</Link></p>
        <div class="grid gap-6 xl:grid-cols-2 xl:items-start">
            <form class="card min-w-0 space-y-5" @submit.prevent="form.put(base, { preserveScroll: true, onSuccess: preview })">
                <p v-if="required" class="text-sm text-ink-muted">Members cannot switch this e-mail off, because it is about their account or a request they made.</p>
                <div class="space-y-1">
                    <label :for="`${id}-s`" class="block text-sm font-medium">Subject</label>
                    <input :id="`${id}-s`" v-model="form.subject" type="text" maxlength="150" :aria-invalid="!!form.errors.subject" class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm" />
                    <p v-for="m in messages('subject')" :key="m" class="text-sm text-bad">{{ m }}</p>
                </div>
                <div class="space-y-1">
                    <label :for="`${id}-b`" class="block text-sm font-medium">Text</label>
                    <textarea :id="`${id}-b`" v-model="form.body" rows="12" maxlength="5000" :aria-invalid="!!form.errors.body" class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm leading-relaxed" />
                    <p class="text-xs text-ink-subtle">Plain text. An empty line starts a new paragraph. The same text is used for every message of this type.</p>
                    <p v-for="m in messages('body')" :key="m" class="text-sm text-bad">{{ m }}</p>
                </div>
                <dl class="space-y-1.5 text-sm">
                    <div v-for="(meaning, name) in placeholders" :key="name"><dt class="inline font-mono">{{ `{${name}\}` }}</dt><dd class="ml-2 inline text-ink-muted">{{ meaning }}</dd></div>
                </dl>
                <div class="flex flex-wrap gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-primary" :disabled="form.processing || !form.isDirty">Save</button>
                    <button type="button" class="btn-secondary" :disabled="http.processing" @click="preview">Update preview</button>
                    <button v-if="changed" type="button" class="btn-secondary" @click="reset">Use the built-in text</button>
                </div>
            </form>
            <section class="card min-w-0" aria-live="polite">
                <h2 class="text-lg font-semibold">Preview</h2>
                <p v-if="failed" class="mt-2 text-sm text-bad">The preview could not be loaded. Try again.</p>
                <template v-if="shown">
                    <p class="mt-2 break-words text-sm"><span class="text-ink-muted">Subject:</span> {{ shown.subject }}</p>
                    <!-- sandbox: no scripts, forms or links can run inside the preview -->
                    <iframe :srcdoc="shown.html" sandbox="" title="Preview of the e-mail" class="mt-3 h-[36rem] w-full rounded-md border border-line bg-white"></iframe>
                </template>
            </section>
        </div>
    </AdminLayout>
</template>
