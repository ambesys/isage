<script setup>
import { reactive } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ claims: Array, organizations: Object });
const notes = reactive({});
const form = useForm({});
const approve = (c) => form.transform(() => ({ note: notes[c.ulid] || null })).post(`/admin/organization-claims/${c.ulid}/approve`, { preserveScroll: true });
const reject = (c) => form.transform(() => ({ reason: notes[c.ulid] || '' })).post(`/admin/organization-claims/${c.ulid}/reject`, { preserveScroll: true });
</script>

<template>
    <AdminLayout title="Organizations">
        <section>
            <h2 class="text-xl font-semibold">Requests awaiting review ({{ claims.length }})</h2>
            <p v-if="form.errors.claim || form.errors.reason" class="mt-2 text-sm text-bad">{{ form.errors.claim || form.errors.reason }}</p>
            <div v-for="c in claims" :key="c.ulid" class="card mt-4 grid gap-4 lg:grid-cols-2">
                <div class="text-sm">
                    <p class="text-lg font-semibold">{{ c.organization.name }}</p>
                    <p class="text-ink-subtle">{{ c.organization.type }} · {{ [c.organization.city, c.organization.country].filter(Boolean).join(', ') }}</p>
                    <p v-if="c.organization.website"><a :href="c.organization.website" target="_blank" rel="noopener" class="text-brand underline">{{ c.organization.website }}</a></p>
                    <p class="mt-2 text-ink-muted">{{ c.organization.description }}</p>
                </div>
                <div class="space-y-2 text-sm">
                    <p><strong>Claimant:</strong> {{ c.claimant.name }}, {{ c.claimant.position }}</p>
                    <p><strong>Work e-mail:</strong> {{ c.claimant.work_email ?? '—' }}</p>
                    <p v-if="c.statement"><strong>Statement:</strong> {{ c.statement }}</p>
                    <p class="text-xs text-ink-subtle">Submitted {{ c.submitted_at }}</p>
                    <p v-if="c.claimant.is_self" class="text-warn">You submitted this request, so you cannot review it.</p>
                    <template v-else>
                        <textarea v-model="notes[c.ulid]" rows="2" placeholder="Note (optional for approval; required reason for rejection)" aria-label="Decision note" class="w-full rounded-md border border-line px-3 py-2"></textarea>
                        <div class="flex gap-2"><button type="button" class="btn-primary" @click="approve(c)">Approve</button><button type="button" class="btn-secondary text-bad" @click="reject(c)">Reject</button></div>
                    </template>
                </div>
            </div>
            <p v-if="!claims.length" class="card mt-4 text-sm text-ink-muted">No pending requests.</p>
        </section>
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
