<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ requests: Object, filters: Object, kinds: Array });
const f = reactive({ status: props.filters.status ?? 'open', kind: props.filters.kind ?? '', assigned: props.filters.assigned ?? '' });
const apply = () => router.get('/admin/verification', { status: f.status, kind: f.kind || undefined, assigned: f.assigned || undefined }, { preserveState: true });
</script>

<template>
    <AdminLayout title="Verification queue">
        <form class="mb-4 flex flex-wrap gap-2" @submit.prevent="apply">
            <label class="sr-only" for="fs">Status</label>
            <select id="fs" v-model="f.status" class="rounded-md border border-line px-3 py-2 text-sm">
                <option value="open">Open</option><option value="submitted">Submitted</option><option value="under_review">Under review</option>
                <option value="more_info_requested">Waiting for member</option><option value="decided">Decided</option><option value="withdrawn">Withdrawn</option>
            </select>
            <label class="sr-only" for="fk">Kind</label>
            <select id="fk" v-model="f.kind" class="rounded-md border border-line px-3 py-2 text-sm"><option value="">All kinds</option><option v-for="k in kinds" :key="k" :value="k">{{ k }}</option></select>
            <label class="sr-only" for="fa">Assignment</label>
            <select id="fa" v-model="f.assigned" class="rounded-md border border-line px-3 py-2 text-sm"><option value="">Anyone</option><option value="me">Assigned to me</option><option value="none">Unassigned</option></select>
            <button class="btn-secondary">Filter</button>
            <Link href="/admin/verification/reason-codes" class="ml-auto self-center text-sm text-brand underline">Reason codes</Link>
        </form>
        <div class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">Request</th><th>Kind</th><th>Member</th><th>Status</th><th>Age</th><th>Reviewer</th></tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="r in requests.data" :key="r.ulid">
                        <td class="p-3"><Link :href="`/admin/verification/${r.ulid}`" class="text-brand underline">{{ r.summary }}</Link><div class="text-xs text-ink-subtle">{{ r.types.join(', ') }}<strong v-if="r.disputed" class="text-warn"> · Disputed</strong></div></td>
                        <td>{{ r.kind }}</td><td>{{ r.requester }}</td><td>{{ r.status }}</td>
                        <td :class="r.overdue ? 'font-semibold text-bad' : ''">{{ r.age_days }} d<span v-if="r.overdue" class="sr-only"> (overdue)</span></td>
                        <td>{{ r.reviewer ?? '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="!requests.data.length" class="card mt-4 text-sm text-ink-muted">Nothing here.</p>
        <Pagination :links="requests.links" />
    </AdminLayout>
</template>
