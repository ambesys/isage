<script setup>
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ notifications: Object });
const open = (n) => router.post(`/app/notifications/${n.id}/read`);
</script>

<template>
    <AppLayout title="Notifications">
        <div class="mb-4 flex justify-end empty:hidden">
            <button v-if="notifications.data.some((n) => !n.read)" type="button" class="btn-secondary" @click="router.post('/app/notifications/read-all', {}, { preserveScroll: true })">Mark all as read</button>
        </div>
        <ul class="space-y-3">
            <li v-for="n in notifications.data" :key="n.id" class="card flex items-start justify-between gap-4" :class="n.read ? 'opacity-75' : ''">
                <div class="min-w-0 break-words">
                    <p class="font-semibold"><span v-if="!n.read" class="sr-only">Unread: </span><span v-if="!n.read" aria-hidden="true" class="mr-2 inline-block h-2 w-2 rounded-full bg-brand"></span>{{ n.title }}</p>
                    <p class="mt-1 text-sm text-ink-muted">{{ n.body }}</p>
                    <p class="mt-1 text-xs text-ink-subtle">{{ n.created_at }}</p>
                </div>
                <button v-if="n.url || !n.read" type="button" class="btn-secondary shrink-0" @click="open(n)">{{ n.url ? 'Open' : 'Mark read' }}</button>
            </li>
        </ul>
        <EmptyState v-if="!notifications.data.length" art="bell" text="You have no notifications. News about your membership and verification requests appears here." />
        <Pagination :links="notifications.links" />
        <template #aside>
            <InfoCard title="Choose what you hear about"><p><Link href="/app/settings/notifications" class="text-brand underline">Notification settings</Link> cover e-mail and in-app messages. Security messages are always sent.</p></InfoCard>
        </template>
    </AppLayout>
</template>
