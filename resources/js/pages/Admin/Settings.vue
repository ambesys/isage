<script setup>
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ groups: Object, assets: Object, assetKinds: Object });
const values = {};
Object.values(props.groups).flat().forEach((s) => (values[s.key] = s.value));
const form = useForm({ values });
const upload = useForm({ kind: null, file: null });
const assetHints = { logo_light: 'PNG or WebP with a transparent background', favicon: 'Square, at least 64 × 64 px', og_default: '1200 × 630 px, shown when a page is shared' };
const groupTitles = { brand: 'Brand identity', social: 'Social links', contact: 'Contact', email: 'E-mail sender', membership: 'Membership', verification: 'Verification', privacy: 'Privacy', seo: 'Search engines', registration: 'Sign-ups', policy: 'Policy', home: 'Homepage' };
const inputType = { int: 'number', email: 'email', url: 'url', color: 'text', bool: 'checkbox', text: 'textarea' };
function uploadAsset(kind, e) { upload.kind = kind; upload.file = e.target.files[0]; upload.post('/admin/settings/assets', { forceFormData: true, preserveScroll: true }); }
const removeAsset = (kind) => upload.delete(`/admin/settings/assets/${kind}`, { preserveScroll: true });
</script>

<template>
    <AdminLayout title="Settings & branding">
        <form class="space-y-6" @submit.prevent="form.put('/admin/settings', { preserveScroll: true })">
            <section v-for="(rows, group) in groups" :key="group" class="form-card space-y-4">
                <h2 class="text-xl font-semibold">{{ groupTitles[group] ?? group }}</h2>
                <div v-for="s in rows" :key="s.key" class="flex items-end gap-3">
                    <div class="flex-1"><Field v-model="form.values[s.key]" :type="inputType[s.type] ?? 'text'" :label="s.label" :error="form.errors[`values.${s.key}`] || form.errors[s.key]" /></div>
                    <span v-if="s.type === 'color'" class="mb-1 h-9 w-9 rounded border border-line" :style="{ background: form.values[s.key] }" aria-hidden="true" />
                </div>
            </section>
            <button class="btn-primary" :disabled="form.processing">Save settings</button>
        </form>

        <section v-if="Object.keys(assetKinds).length" class="form-card mt-6 space-y-4">
            <h2 class="text-xl font-semibold">Brand images</h2>
            <div v-for="(label, kind) in assetKinds" :key="kind" class="flex items-center gap-4">
                <img v-if="assets[kind]" :src="assets[kind]" :alt="label" class="h-12 w-auto rounded border border-line bg-paper p-1" />
                <span v-else class="text-sm text-ink-subtle">Placeholder in use</span>
                <span class="flex-1 text-sm">{{ label }}<span class="block text-xs text-ink-subtle">{{ assetHints[kind] }}</span></span>
                <label class="btn-secondary cursor-pointer">Upload<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="uploadAsset(kind, $event)" /></label>
                <button v-if="assets[kind]" type="button" class="text-sm text-bad underline" @click="removeAsset(kind)">Remove</button>
            </div>
            <p v-if="upload.errors.file" class="text-sm text-bad">{{ upload.errors.file }}</p>
        </section>
    </AdminLayout>
</template>
