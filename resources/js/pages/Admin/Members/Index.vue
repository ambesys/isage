<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ members: Object, filters: Object, statuses: Array });
const f = reactive({ q: props.filters.q ?? '', status: props.filters.status ?? '' });
const search = () => router.get('/admin/members', { q: f.q || undefined, status: f.status || undefined }, { preserveState: true });
</script>

<template>
    <AdminLayout title="Members">
        <form class="mb-4 flex flex-wrap gap-2" @submit.prevent="search">
            <input v-model="f.q" type="search" placeholder="Name, username or exact e-mail" aria-label="Search members" class="w-72 rounded-md border border-line px-3 py-2 text-sm" />
            <select v-model="f.status" aria-label="Status" class="rounded-md border border-line px-3 py-2 text-sm">
                <option value="">All statuses</option><option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
            </select>
            <button class="btn-secondary">Search</button>
        </form>
        <div class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="w-full text-sm">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">Name</th><th>E-mail</th><th>Status</th><th>Joined</th></tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="m in members.data" :key="m.ulid">
                        <td class="p-3"><Link :href="`/admin/members/${m.ulid}`" class="font-semibold text-brand underline">{{ m.name }}</Link><div class="text-xs text-ink-subtle">@{{ m.username }}</div></td>
                        <td>{{ m.email ?? '—' }} <span v-if="!m.verified" class="text-xs text-warn">(unverified)</span></td>
                        <td>{{ m.status }}</td>
                        <td>{{ m.joined }}</td>
                    </tr>
                    <tr v-if="!members.data.length"><td colspan="4" class="p-6 text-center text-ink-muted">No members found.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="members.links" />
    </AdminLayout>
</template>
