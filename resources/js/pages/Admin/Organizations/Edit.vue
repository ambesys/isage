<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ organization: Object, publicUrl: String, types: Array, countries: Object });
const { ulid, ...details } = props.organization;
const form = useForm(details);
const typeOptions = props.types.map((t) => ({ value: t.id, label: t.name }));
</script>

<template>
    <AdminLayout title="Edit organization">
        <p class="mb-6 flex flex-wrap gap-4 text-sm">
            <Link href="/admin/organizations" class="text-brand underline">← Back to organizations</Link>
            <a v-if="publicUrl" :href="publicUrl" class="text-brand underline">View public page</a>
        </p>
        <form class="form-card space-y-5" @submit.prevent="form.put(`/admin/organizations/${ulid}`)">
            <p class="text-sm text-ink-muted">Use this to correct a mistake or after an official renaming. Badges of members at this organization will show the new name. Never turn a page into a different organization.</p>
            <Field v-model="form.official_name" label="Official name" required :maxlength="300" :error="form.errors.official_name" />
            <div class="grid gap-5 sm:grid-cols-2">
                <Field v-model="form.organization_type_id" type="select" label="Type" required :options="typeOptions" :error="form.errors.organization_type_id" />
                <Field v-model="form.country_code" type="select" label="Country" required :options="countries" :error="form.errors.country_code" />
            </div>
            <p class="text-xs text-ink-subtle">The representatives are told, and the change is kept in the audit log.</p>
            <button class="btn-primary" :disabled="form.processing || !form.isDirty">Save</button>
        </form>
    </AdminLayout>
</template>
