<script setup>
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ current: Object, history: Array, scopes: Array });
const form = useForm({ pattern: props.current.pattern, scope: props.current.scope });
</script>

<template>
    <AdminLayout title="Membership number format">
        <section class="card max-w-2xl space-y-4">
            <p class="text-sm">Current example: <span class="font-mono font-semibold">{{ current.example }}</span></p>
            <p class="text-sm text-ink-muted">The prefix <span class="font-mono">{{ current.prefix }}</span> comes from Settings &amp; branding. Changes apply only to memberships issued from now on; numbers already issued never change and are never reused.</p>
            <form class="space-y-4" @submit.prevent="form.post('/admin/membership-formats', { preserveScroll: true })">
                <Field v-model="form.pattern" label="Pattern" required :error="form.errors.pattern" help="Tokens: {PREFIX} {CODE} {YYYY} {SEQ:6} (4–9 digits). Separators: - or /." />
                <Field v-model="form.scope" type="select" label="Sequence" :options="scopes.map((s) => ({ value: s, label: s === 'global_year' ? 'One sequence per year (recommended)' : 'One sequence per category per year' }))" :error="form.errors.scope" />
                <button class="btn-primary" :disabled="form.processing">Save new version</button>
            </form>
        </section>
        <section class="mt-8">
            <h2 class="text-xl font-semibold">Versions</h2>
            <ul class="mt-3 space-y-1 text-sm"><li v-for="(f, i) in history" :key="i"><span class="font-mono">{{ f.prefix }} · {{ f.pattern }}</span> · {{ f.scope }} · from {{ f.effective_from }} <strong v-if="f.current">(current)</strong></li></ul>
        </section>
    </AdminLayout>
</template>
