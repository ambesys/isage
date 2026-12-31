<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ pendingClaims: Number, rorUpdates: Number, identifiers: Number, emailDomains: Number, organizations: Object });
</script>

<template>
    <AdminLayout title="Organizations">
        <p class="-mt-4 mb-6 text-sm"><Link href="/admin/memberships" class="text-brand underline">Organization memberships and certificates</Link> · <Link href="/admin/organizations/partners" class="text-brand underline">Partner journals</Link></p>
        <p class="card text-sm">
            {{ pendingClaims }} organization claim(s) awaiting review.
            <Link href="/admin/verification?kind=organization" class="text-brand underline">Review them with their evidence in the verification queue</Link>.
        </p>
        <p v-if="rorUpdates" class="card mt-4 text-sm">
            {{ rorUpdates }} change(s) in ROR need a decision.
            <Link href="/admin/organizations/ror-updates" class="text-brand underline">Review ROR updates</Link>.
        </p>
        <p v-if="identifiers" class="card mt-4 text-sm">
            {{ identifiers }} identifier(s) added by representatives need a check.
            <Link href="/admin/organizations/identifiers" class="text-brand underline">Review identifiers</Link>.
        </p>
        <p v-if="emailDomains" class="card mt-4 text-sm">
            {{ emailDomains }} e-mail domain(s) need a check before members can confirm a work e-mail.
            <Link href="/admin/organizations/email-domains" class="text-brand underline">Review e-mail domains</Link>.
        </p>
        <section class="mt-10">
            <h2 class="text-xl font-semibold">All organizations</h2>
            <div class="mt-4 overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
                <table class="data-table">
                    <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">Name</th><th>Type</th><th>Country</th><th>Status</th><th>Verification</th><th></th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="o in organizations.data" :key="o.ulid">
                            <td class="p-3"><a v-if="o.public_url" :href="o.public_url" class="text-brand underline">{{ o.name }}</a><span v-else>{{ o.name }}</span></td>
                            <td>{{ o.type }}</td><td>{{ o.country }}</td><td>{{ o.status }}</td><td>{{ o.verification }}</td>
                            <td class="space-x-3 whitespace-nowrap p-3"><Link :href="`/admin/organizations/${o.ulid}/edit`" class="text-brand underline" :aria-label="`Edit ${o.name}`">Edit</Link><Link v-if="['active', 'pending'].includes(o.status)" :href="`/admin/organizations/${o.ulid}/merge`" class="text-brand underline" :aria-label="`Merge ${o.name} into another page`">Merge…</Link></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="organizations.links" />
        </section>
    </AdminLayout>
</template>
