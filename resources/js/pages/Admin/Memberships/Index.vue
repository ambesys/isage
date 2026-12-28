<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Avatar from '../../../components/Avatar.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ memberships: Object, filters: Object, statuses: Array });
const f = reactive({ q: props.filters.q ?? '', status: props.filters.status ?? '' });
const search = () => router.get('/admin/memberships', { q: f.q || undefined, status: f.status || undefined }, { preserveState: true });
</script>

<template>
    <AdminLayout title="Memberships">
        <p class="-mt-4 mb-6 text-sm text-ink-muted">IDs, categories and certificates of people and organizations. Sign-in accounts are under <Link href="/admin/members" class="text-brand underline">Members</Link>.</p>
        <form class="mb-4 flex flex-wrap gap-2" role="search" @submit.prevent="search">
            <label class="sr-only" for="q">Search</label>
            <input id="q" v-model="f.q" placeholder="ID or name" class="rounded-md border border-line px-3 py-2 text-sm" />
            <label class="sr-only" for="st">Status</label>
            <select id="st" v-model="f.status" class="rounded-md border border-line px-3 py-2 text-sm"><option value="">Any status</option><option v-for="s in statuses" :key="s" :value="s">{{ s }}</option></select>
            <button class="btn-secondary">Search</button>
        </form>
        <div class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">ID</th><th>Holder</th><th>Category</th><th>Status</th><th>Since</th></tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="m in memberships.data" :key="m.ulid">
                        <td class="p-3 font-mono"><Link :href="`/admin/memberships/${m.ulid}`" class="text-brand underline">{{ m.public_id ?? '(pending)' }}</Link></td>
                        <td><div class="flex items-center gap-3 py-2"><Avatar :name="m.holder" :src="m.photo" :square="m.holder_type === 'organization'" /><div>{{ m.holder }} <span class="text-xs text-ink-subtle">{{ m.holder_type }}</span></div></div></td><td>{{ m.category }}</td><td>{{ m.status }}</td><td>{{ m.activated_at }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="memberships.links" />
    </AdminLayout>
</template>
