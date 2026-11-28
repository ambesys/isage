<script setup>
import { reactive } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ codes: Array });
const drafts = reactive(Object.fromEntries(props.codes.map((c) => [c.id, { label: c.label, member_message: c.member_message, is_active: c.is_active }])));
const form = useForm({ code: '', applies_to: 'reject', label: '', member_message: '' });
</script>

<template>
    <AdminLayout title="Verification reason codes">
        <div class="space-y-3">
            <div v-for="c in codes" :key="c.id" class="card grid gap-2 text-sm md:grid-cols-[12rem_1fr_auto]">
                <div><p class="font-mono">{{ c.code }}</p><p class="text-xs text-ink-subtle">{{ c.applies_to }}</p></div>
                <div class="space-y-2">
                    <input v-model="drafts[c.id].label" :aria-label="`Label for ${c.code}`" class="w-full rounded border border-line px-2 py-1" />
                    <textarea v-model="drafts[c.id].member_message" rows="2" :aria-label="`Member message for ${c.code}`" class="w-full rounded border border-line px-2 py-1"></textarea>
                    <label class="flex items-center gap-2"><input v-model="drafts[c.id].is_active" type="checkbox" /> Active</label>
                </div>
                <button type="button" class="btn-secondary self-start" @click="router.put(`/admin/verification/reason-codes/${c.id}`, drafts[c.id], { preserveScroll: true })">Save</button>
            </div>
        </div>
        <form class="card mt-8 max-w-2xl space-y-3" @submit.prevent="form.post('/admin/verification/reason-codes', { preserveScroll: true, onSuccess: () => form.reset() })">
            <h2 class="text-lg font-semibold">Add a reason</h2>
            <Field v-model="form.code" label="Code (lowercase, underscores)" required :error="form.errors.code" />
            <Field v-model="form.applies_to" type="select" label="Used for" :options="[{ value: 'reject', label: 'Rejection' }, { value: 'request_info', label: 'Request for information' }, { value: 'revoke', label: 'Revocation' }]" />
            <Field v-model="form.label" label="Label (staff)" required :error="form.errors.label" />
            <Field v-model="form.member_message" type="textarea" label="Message shown to the member" required :error="form.errors.member_message" />
            <button class="btn-primary" :disabled="form.processing">Add</button>
        </form>
    </AdminLayout>
</template>
