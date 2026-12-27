<script setup>
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import BrandImages from '../../components/BrandImages.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ groups: Object, assets: Object, uploaded: Array, canBrand: Boolean });
const values = {};
Object.values(props.groups).flat().forEach((s) => (values[s.key] = s.value));
const form = useForm({ values });
const groupTitles = { brand: 'Brand identity', social: 'Social links', contact: 'Contact', email: 'E-mail sender', membership: 'Membership', verification: 'Verification', privacy: 'Privacy', seo: 'Search engines', registration: 'Sign-ups', policy: 'Policy', home: 'Homepage' };
const inputType = { int: 'number', email: 'email', url: 'url', color: 'text', bool: 'checkbox', text: 'textarea' };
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

        <BrandImages v-if="canBrand" :assets="assets" :uploaded="uploaded" />
    </AdminLayout>
</template>
