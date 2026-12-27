<script setup>
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';

const props = defineProps({ templates: Array, placeholders: Array });
const drafts = reactive(Object.fromEntries(props.templates.map((t) => [t.ulid, { name: t.name, body_text: t.body_text, disclaimer_text: t.disclaimer_text }])));
const errors = reactive({});
const save = (t) => router.put(`/admin/certificate-templates/${t.ulid}`, drafts[t.ulid], { preserveScroll: true, onError: (e) => (errors[t.ulid] = e), onSuccess: () => (errors[t.ulid] = {}) });
</script>

<template>
    <AdminLayout title="Certificate templates">
        <p class="mb-4 text-sm text-ink-muted">Placeholders: <span class="font-mono">{{ placeholders.join(' ') }}</span>. The brand name, colours and logo come from Settings &amp; branding when each PDF is made. The disclaimer is mandatory.</p>
        <section v-for="t in templates" :key="t.ulid" class="card mb-6 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-semibold">{{ t.holder_type }} · v{{ t.version }} <span v-if="t.is_active" class="ml-2 rounded-full border border-ok px-2 text-xs text-ok">active</span></h2>
                <div class="flex gap-2">
                    <a :href="`/admin/certificate-templates/${t.ulid}/preview`" target="_blank" rel="noopener" class="btn-secondary">Preview PDF<span class="sr-only">, opens in a new window</span></a>
                    <button v-if="!t.is_active" type="button" class="btn-secondary" @click="router.post(`/admin/certificate-templates/${t.ulid}/activate`, {}, { preserveScroll: true })">Activate</button>
                </div>
            </div>
            <label class="block text-sm font-medium" :for="`n-${t.ulid}`">Name</label>
            <input :id="`n-${t.ulid}`" v-model="drafts[t.ulid].name" class="w-full rounded-md border border-line px-3 py-2 text-sm" />
            <label class="block text-sm font-medium" :for="`b-${t.ulid}`">Body text</label>
            <textarea :id="`b-${t.ulid}`" v-model="drafts[t.ulid].body_text" rows="3" class="w-full rounded-md border border-line px-3 py-2 text-sm"></textarea>
            <p v-if="errors[t.ulid]?.body_text" class="text-sm text-bad">{{ errors[t.ulid].body_text }}</p>
            <label class="block text-sm font-medium" :for="`d-${t.ulid}`">Disclaimer (mandatory)</label>
            <textarea :id="`d-${t.ulid}`" v-model="drafts[t.ulid].disclaimer_text" rows="4" class="w-full rounded-md border border-line px-3 py-2 text-sm"></textarea>
            <p v-if="errors[t.ulid]?.disclaimer_text" class="text-sm text-bad">{{ errors[t.ulid].disclaimer_text }}</p>
            <button type="button" class="btn-primary" @click="save(t)">Save as new version</button>
        </section>
    </AdminLayout>
</template>
