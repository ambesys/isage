<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import AuthorityFields from '../../../components/AuthorityFields.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ types: Array, countries: Object });
const form = useForm({
    official_name: '', short_name: '', organization_type_id: null, description: '', country_code: null, region: '', city: '',
    website_url: '', public_email: '', address: '', established_year: null,
    claimant_position: '', claimant_work_email: '', statement: '', authority_confirmed: false,
});
const typeOptions = props.types.map((t) => ({ value: t.id, label: t.name }));
</script>

<template>
    <AppLayout title="Register an organization">
        <form class="space-y-6" @submit.prevent="form.post('/app/organizations')">
            <p class="form-card text-sm">Universities and research institutes are often here already. <Link href="/app/organizations/claim" class="text-brand underline">Look for yours first and claim its page</Link>.</p>
            <section class="form-card space-y-5">
                <h2 class="text-xl font-semibold">Organization</h2>
                <Field v-model="form.official_name" label="Official name" required :error="form.errors.official_name" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="form.short_name" label="Short name or acronym" :error="form.errors.short_name" />
                    <Field v-model="form.organization_type_id" type="select" label="Type" required :options="typeOptions" :error="form.errors.organization_type_id" />
                </div>
                <div class="grid gap-5 sm:grid-cols-3">
                    <Field v-model="form.country_code" type="select" label="Country" required :options="countries" :error="form.errors.country_code" />
                    <Field v-model="form.region" label="Region / state" :error="form.errors.region" />
                    <Field v-model="form.city" label="City" :error="form.errors.city" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="form.website_url" type="url" label="Official website" placeholder="https://" :error="form.errors.website_url" />
                    <Field v-model="form.established_year" type="number" label="Year established" :error="form.errors.established_year" />
                </div>
                <Field v-model="form.description" type="textarea" label="Description" :maxlength="5000" :error="form.errors.description" />
            </section>
            <AuthorityFields :form="form" />
            <button class="btn-primary" :disabled="form.processing">Submit for review</button>
        </form>
        <template #aside>
            <InfoCard title="What happens next">
                <ol class="list-decimal space-y-1.5 pl-5"><li>Our staff review your request.</li><li>The organization profile stays private until they approve it.</li><li>You then become its owner and can add other representatives.</li></ol>
            </InfoCard>
            <InfoCard title="What helps the review"><p>A work e-mail address on the organization's own domain, and its official website.</p></InfoCard>
        </template>
    </AppLayout>
</template>
