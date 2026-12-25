<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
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
            <section class="form-card space-y-5">
                <h2 class="text-xl font-semibold">Your authority</h2>
                <Field v-model="form.claimant_position" label="Your position at this organization" required :error="form.errors.claimant_position" />
                <Field v-model="form.claimant_work_email" type="email" label="Your work e-mail at this organization" help="An address on the organization's own domain makes review faster. It is not shown publicly." :error="form.errors.claimant_work_email" />
                <Field v-model="form.statement" type="textarea" label="Anything reviewers should know" :maxlength="2000" :error="form.errors.statement" />
                <Field v-model="form.authority_confirmed" type="checkbox" label="I confirm I am authorised to represent this organization." :error="form.errors.authority_confirmed" />
                <p v-if="form.errors.authority_confirmed" class="text-sm text-bad">{{ form.errors.authority_confirmed }}</p>
            </section>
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
