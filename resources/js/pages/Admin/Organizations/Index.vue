<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ pendingClaims: Number, organizations: Object });
</script>

<template>
    <AdminLayout title="Organizations">
        <p class="card text-sm">
            {{ pendingClaims }} organization claim(s) awaiting review.
            <Link href="/admin/verification?kind=organization" class="text-brand underline">Review them with their evidence in the verification queue</Link>.
        </p>
        <section class="mt-10">
            <h2 class="text-xl font-semibold">All organizations</h2>
            <div class="mt-4 overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
                <table class="w-full text-sm">
                    <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">Name</th><th>Type</th><th>Country</th><th>Status</th><th>Verification</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="o in organizations.data" :key="o.ulid">
                            <td class="p-3"><a v-if="o.public_url" :href="o.public_url" class="text-brand underline">{{ o.name }}</a><span v-else>{{ o.name }}</span></td>
                            <td>{{ o.type }}</td><td>{{ o.country }}</td><td>{{ o.status }}</td><td>{{ o.verification }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pagination :links="organizations.links" />
        </section>
    </AdminLayout>
</template>
