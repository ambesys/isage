<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
defineProps({ represented: Array, claims: Array });
const statusLabel = { submitted: 'Awaiting review', approved: 'Approved', rejected: 'Not approved', withdrawn: 'Withdrawn' };
</script>

<template>
    <AppLayout title="Organizations I manage">
        <section class="card">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Organizations I represent</h2>
                <div class="flex flex-wrap gap-3">
                    <Link href="/app/organizations/claim" class="btn-secondary">Claim a page</Link>
                    <Link href="/app/organizations/propose" class="btn-secondary">Register a new one</Link>
                </div>
            </div>
            <ul v-if="represented.length" class="mt-4 divide-y divide-line">
                <li v-for="o in represented" :key="o.ulid" class="flex items-center justify-between gap-4 py-3">
                    <div><p class="font-semibold">{{ o.name }}</p><p class="text-xs text-ink-subtle">{{ o.type }} · your role: {{ o.role }}</p></div>
                    <Link :href="`/app/org/${o.ulid}`" class="btn-secondary shrink-0">Manage<span class="sr-only"> {{ o.name }}</span></Link>
                </li>
            </ul>
            <p v-else class="mt-4 text-sm text-ink-muted">This is only for people who run an organization's page. To show where you work or study, <Link href="/app/profile/edit/affiliations?add=affiliations" class="text-brand underline">add it to your profile</Link>.</p>
        </section>
        <section v-if="claims.length" class="card mt-6">
            <h2 class="text-xl font-semibold">My requests</h2>
            <ul class="mt-4 divide-y divide-line text-sm">
                <li v-for="c in claims" :key="c.ulid" class="py-3">
                    <p class="font-semibold">{{ c.organization }}</p>
                    <p class="text-ink-subtle">{{ statusLabel[c.status] ?? c.status }} · submitted {{ c.submitted_at }}</p>
                    <p v-if="c.reason" class="mt-1 text-bad">Reason: {{ c.reason }}</p>
                </li>
            </ul>
        </section>
        <template #aside>
            <InfoCard title="Who controls a page"><p>Naming an organization on your profile does not give you control of its page. That needs an approved request.</p></InfoCard>
        </template>
    </AppLayout>
</template>
