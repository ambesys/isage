<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ show: String, open: Number, months: Number, messages: Object });
const tabs = [{ key: 'open', label: 'Open' }, { key: 'closed', label: 'Closed' }];
</script>

<template>
    <AdminLayout title="Contact messages">
        <nav aria-label="Messages" class="mb-4 flex flex-wrap gap-2 text-sm">
            <Link v-for="t in tabs" :key="t.key" :href="`/admin/messages?show=${t.key}`" class="rounded-md px-3 py-2" :class="show === t.key ? 'bg-brand text-white' : 'border border-line bg-paper'" :aria-current="show === t.key ? 'page' : undefined">{{ t.label }}<template v-if="t.key === 'open'"> ({{ open }})</template></Link>
        </nav>
        <p v-if="show === 'closed'" class="mb-4 text-sm text-ink-muted">Closed messages are deleted after {{ months }} months.</p>
        <ul v-if="messages.data.length" class="space-y-3">
            <li v-for="m in messages.data" :key="m.id" class="card flex flex-col gap-2 break-words p-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <h2 class="font-semibold"><Link :href="`/admin/messages/${m.id}`" class="text-brand underline">{{ m.subject }}</Link></h2>
                    <p class="text-sm text-ink-muted">{{ m.name }} · {{ m.category }}</p>
                </div>
                <p class="shrink-0 text-sm text-ink-subtle">{{ m.since }}</p>
            </li>
        </ul>
        <EmptyState v-else :text="show === 'open' ? 'No open messages.' : 'No closed messages.'" />
        <Pagination :links="messages.links" />
    </AdminLayout>
</template>
