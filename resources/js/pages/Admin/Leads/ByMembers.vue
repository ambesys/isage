<script setup>
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ members: Object, days: String, total: Number, share: Number });
const show = (days) => router.get('/admin/leads/by-members', { days: days || undefined }, { preserveState: true });
</script>

<template>
    <AdminLayout title="Invited by members">
        <p class="mb-4 text-sm"><Link href="/admin/leads" class="underline">All leads</Link></p>
        <p class="mb-4 max-w-reading text-sm text-ink-muted">How many people joined through each member's own link. Use it to say thank you. Name a member in the news or on the blog only if they allowed it, and list names from A to Z, not as a ranking.</p>
        <div class="mb-4 flex flex-wrap items-center gap-3 text-sm">
            <label>Joined in <select :value="days ?? ''" class="ml-1 rounded-md border border-line bg-paper px-3 py-2" @change="show($event.target.value)">
                <option value="">all time</option><option value="30">the last 30 days</option><option value="90">the last 90 days</option>
            </select></label>
            <span class="text-ink-muted">{{ total.toLocaleString('en') }} in all</span>
        </div>
        <EmptyState v-if="!members.data.length" text="Nobody has joined through a member's link in this time." />
        <div v-else class="card overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="text-left text-ink-subtle"><th scope="col" class="py-2 pr-4 font-medium">Member</th><th scope="col" class="py-2 pr-4 font-medium">Joined</th><th scope="col" class="py-2 pr-4 font-medium">Profile at least {{ share }}% complete</th><th scope="col" class="py-2 font-medium">May we name them?</th></tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="m in members.data" :key="m.ulid">
                        <th scope="row" class="py-3 pr-4 text-left font-semibold"><a v-if="m.username" :href="`/profile/${m.username}`" target="_blank" rel="noopener" class="underline">{{ m.name }}<span class="sr-only">, opens in a new tab</span></a><template v-else>{{ m.name }}</template></th>
                        <td class="py-3 pr-4">{{ m.joined }}</td><td class="py-3 pr-4">{{ m.started }}</td>
                        <td class="py-3"><span :class="m.may_thank ? 'font-semibold text-ok' : 'text-ink-muted'">{{ m.may_thank ? 'Yes' : 'No, do not name' }}</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="members.links" />
    </AdminLayout>
</template>
