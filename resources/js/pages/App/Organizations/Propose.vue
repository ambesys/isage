<script setup>
import { computed, ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Breadcrumbs from '../../../components/Breadcrumbs.vue';
import AuthorityFields from '../../../components/AuthorityFields.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import RegistryLookup from '../../../components/RegistryLookup.vue';

const props = defineProps({ types: Array, countries: Object, journal: Object });
const form = useForm({
    official_name: '', short_name: '', organization_type_id: null, description: '', country_code: null, region: '', city: '',
    website_url: '', public_email: '', address: '', established_year: null,
    identifiers: { issn_print: '', issn_online: '', lei: '' },
    claimant_position: '', claimant_work_email: '', statement: '', authority_confirmed: false,
});
const typeOptions = props.types.map((t) => ({ value: t.id, label: t.name }));
const kind = computed(() => ({ academic_journal: 'journal', company: 'company' })[props.types.find((t) => t.id === form.organization_type_id)?.code]);
const companySearch = ref('');
const journalSearch = ref('');

function use(result) {
    form.official_name = result.name;
    form.website_url ||= result.website ?? '';
    if (result.lei) form.identifiers.lei = result.lei;
    if (result.city) form.city = result.city;
    if (props.countries[result.country_code]) form.country_code = result.country_code;
    if (result.issn_print || result.issn_online) {
        form.identifiers.issn_print = result.issn_print ?? '';
        form.identifiers.issn_online = result.issn_online ?? '';
    }
}

// From the journal directory: start with the journal that was chosen there.
if (props.journal) {
    form.organization_type_id = props.types.find((t) => t.code === 'academic_journal')?.id ?? null;
    use(props.journal);
}

// Only the numbers that fit the chosen type are sent.
const submit = () => form.transform((data) => ({
    ...data,
    identifiers: { journal: { issn_print: data.identifiers.issn_print, issn_online: data.identifiers.issn_online }, company: { lei: data.identifiers.lei } }[kind.value] ?? null,
})).post('/app/organizations');
</script>

<template>
    <AppLayout title="Register an organization">
        <template #trail><Breadcrumbs :trail="[{ label: 'Dashboard', href: '/app' }, { label: 'Organizations I manage', href: '/app/organizations' }, { label: 'Register an organization' }]" /></template>
        <form class="space-y-6" @submit.prevent="submit">
            <p class="form-card text-sm">Universities and research institutes are often here already. <Link href="/app/organizations/claim" class="text-brand underline">Look for yours first and claim its page</Link>.</p>
            <section class="form-card space-y-5">
                <h2 class="text-xl font-semibold">Organization</h2>
                <Field v-model="form.organization_type_id" type="select" label="Type" required :options="typeOptions" :error="form.errors.organization_type_id" />
                <RegistryLookup v-if="kind === 'journal'" key="journal" url="/app/lookup/journals" :term="journalSearch" suggest
                    button="Search journals" invalid="Enter at least three letters of the title, or a complete ISSN such as 2049-3630." @use="use">
                    <Field v-model="journalSearch" label="Search by title or ISSN" />
                    <template #note>Names and ISSNs come from Crossref, and from OpenAlex if Crossref does not know the ISSN. A match shows that the ISSN exists. It does not show who owns the journal or how good it is. If yours is missing, fill in the form yourself.</template>
                </RegistryLookup>
                <RegistryLookup v-else-if="kind === 'company'" key="company" url="/app/lookup/companies" :term="companySearch"
                    button="Search companies" invalid="Enter at least three letters of the legal name, or a complete LEI." @use="use">
                    <Field v-model="companySearch" label="Search by legal name or LEI" />
                    <template #note>We look in GLEIF, the public register of legal entities. Many companies are not in it. If yours is missing, fill in the form yourself.</template>
                </RegistryLookup>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="form.official_name" label="Official name" required :error="form.errors.official_name" />
                    <Field v-model="form.short_name" label="Short name or acronym" :error="form.errors.short_name" />
                </div>
                <div v-if="kind === 'journal'" class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="form.identifiers.issn_print" label="ISSN (print)" placeholder="1234-567X" :error="form.errors['identifiers.issn_print']" />
                    <Field v-model="form.identifiers.issn_online" label="ISSN (online)" placeholder="1234-567X" :error="form.errors['identifiers.issn_online']" />
                </div>
                <Field v-if="kind === 'company'" v-model="form.identifiers.lei" label="LEI (Legal Entity Identifier)" help="Optional. 20 letters and digits." :error="form.errors['identifiers.lei']" />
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
