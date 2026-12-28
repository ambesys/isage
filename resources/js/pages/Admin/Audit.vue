<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import Pagination from '../../components/Pagination.vue';

const props = defineProps({ entries: Object, filters: Object });
const action = ref(props.filters.action);
const filter = () => router.get('/admin/audit', { action: action.value || undefined }, { preserveState: true });
</script>

<template>
    <AdminLayout title="Audit log">
        <form class="mb-4 flex gap-2" @submit.prevent="filter">
            <input v-model="action" type="search" placeholder="Filter by action prefix, e.g. organization." aria-label="Action prefix" class="w-80 rounded-md border border-line px-3 py-2 text-sm" />
            <button class="btn-secondary">Filter</button>
        </form>
        <div class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">When</th><th>Action</th><th>Actor</th><th>Subject</th><th>Details</th></tr></thead>
                <tbody class="divide-y divide-line align-top">
                    <tr v-for="e in entries.data" :key="e.ulid">
                        <td class="p-3 whitespace-nowrap">{{ e.at }}</td><td class="font-mono">{{ e.action }}</td>
                        <td>{{ e.actor_type }}<span v-if="e.actor_user_id"> #{{ e.actor_user_id }}</span><span v-if="e.actor_name" class="block">{{ e.actor_name }}</span></td><td>{{ e.subject ?? '—' }}</td>
                        <td><pre v-if="e.changes" class="max-w-md overflow-x-auto text-xs">{{ JSON.stringify(e.changes) }}</pre></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="entries.links" />
    </AdminLayout>
</template>
