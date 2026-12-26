<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ show: String, counts: Object, cases: Object });
const tabs = [{ key: 'open', label: 'Open' }, { key: 'appeals', label: 'Appeals' }, { key: 'closed', label: 'Closed' }];
const empty = { open: 'No open cases.', appeals: 'No open appeals.', closed: 'No closed cases.' };
</script>

<template>
    <AdminLayout title="Reported members">
        <nav aria-label="Cases" class="mb-4 flex flex-wrap gap-2 text-sm">
            <Link v-for="t in tabs" :key="t.key" :href="`/admin/moderation?show=${t.key}`" class="rounded-md px-3 py-2" :class="show === t.key ? 'bg-brand text-white' : 'border border-line bg-paper'" :aria-current="show === t.key ? 'page' : undefined">{{ t.label }}<template v-if="counts[t.key] !== undefined"> ({{ counts[t.key] }})</template></Link>
        </nav>
        <ul v-if="cases.data.length" class="space-y-3">
            <li v-for="c in cases.data" :key="c.id" class="card flex flex-col gap-3 break-words p-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p v-if="c.urgent" class="text-sm font-semibold text-bad">Urgent</p>
                    <h2 class="font-semibold"><Link :href="`/admin/moderation/${c.id}`" class="text-brand underline">{{ c.name }}</Link></h2>
                    <p class="text-sm text-ink-muted">{{ c.reasons.join(' · ') || 'Opened by staff' }}</p>
                </div>
                <p class="shrink-0 text-sm text-ink-subtle sm:text-right"><template v-if="c.outcome">{{ c.outcome }}<br /></template>{{ c.reports }} {{ c.reports === 1 ? 'report' : 'reports' }} · {{ c.since }}</p>
            </li>
        </ul>
        <EmptyState v-else :text="empty[show]" />
        <Pagination :links="cases.links" />
    </AdminLayout>
</template>
