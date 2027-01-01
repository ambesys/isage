<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Breadcrumbs from '../../../components/Breadcrumbs.vue';
import AuthorityFields from '../../../components/AuthorityFields.vue';
import InfoCard from '../../../components/InfoCard.vue';
import OrgPicker from '../../../components/OrgPicker.vue';

const props = defineProps({ organization: Object });
const form = useForm({
    organization: { ulid: props.organization?.ulid ?? null, ror_id: props.organization?.ror_id ?? null, name: props.organization?.name ?? '' },
    claimant_position: '', claimant_work_email: '', statement: '', authority_confirmed: false,
});
const orgError = computed(() => form.errors.organization ?? form.errors['organization.ulid'] ?? form.errors['organization.ror_id']);
const mine = `/app/profile/edit/affiliations?add=affiliations${props.organization ? (props.organization.ulid ? `&organization=${props.organization.ulid}` : `&ror=${props.organization.ror_id.split('/').pop()}`) : ''}`;
</script>

<template>
    <AppLayout title="Claim an organization page">
        <template #trail><Breadcrumbs :trail="[{ label: 'Dashboard', href: '/app' }, { label: 'Organizations I manage', href: '/app/organizations' }, { label: 'Claim a page' }]" /></template>
        <form class="space-y-6" @submit.prevent="form.post('/app/organizations/claim')">
            <section class="form-card flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0 flex-1 basis-64"><h2 class="text-xl font-semibold">Do you only work or study there?</h2><p class="mt-1 text-sm text-ink-muted">Then you do not need this form. Add it to your profile, without approval.</p></div>
                <Link :href="mine" class="btn-primary shrink-0">Add to my profile</Link>
            </section>
            <section class="form-card space-y-5">
                <div><h2 class="text-xl font-semibold">Organization</h2><p class="mt-1 text-sm text-ink-muted">For people whom the organization asked to run its page.</p></div>
                <div v-if="organization" class="text-sm">
                    <p class="text-base font-semibold">{{ organization.name }}</p>
                    <p class="text-ink-muted">{{ organization.type }} · {{ organization.place }}</p>
                    <p v-if="orgError" class="mt-2 text-bad" role="alert">{{ orgError }}</p>
                    <Link href="/app/organizations/claim" class="mt-2 inline-block text-brand underline">Choose another organization</Link>
                </div>
                <OrgPicker v-else v-model="form.organization" label="Find your organization" required must-choose :error="orgError" />
                <p class="text-sm text-ink-muted">Not in the list? <Link href="/app/organizations/propose" class="text-brand underline">Register a new organization</Link>.</p>
            </section>
            <AuthorityFields :form="form" />
            <button class="btn-primary" :disabled="form.processing">Send request</button>
        </form>
        <template #aside>
            <InfoCard title="What happens next">
                <ol class="list-decimal space-y-1.5 pl-5"><li>Our staff check that you may represent the organization.</li><li>The page stays as it is until they decide.</li><li>Once approved, you become its owner and can add other representatives.</li></ol>
            </InfoCard>
            <InfoCard title="If someone already manages it"><p>A page has one owner to begin with. Ask that person to invite you from their workspace.</p></InfoCard>
        </template>
    </AppLayout>
</template>
