<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import SettingsMenu from '../../../components/SettingsMenu.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ blocked: Array });
const busy = ref(null);
const unblock = (id) => router.delete(`/app/network/blocked/${id}`, { preserveScroll: true, onStart: () => { busy.value = id; }, onFinish: () => { busy.value = null; } });
</script>

<template>
    <AppLayout title="Blocked members">
        <section class="card">
            <ul v-if="props.blocked.length" class="divide-y divide-line">
                <li v-for="b in props.blocked" :key="b.id" class="flex items-center justify-between gap-4 py-4 first:pt-0 last:pb-0">
                    <div class="min-w-0 break-words">
                        <p class="font-semibold">{{ b.name }}</p>
                        <p class="text-sm text-ink-muted">Blocked on {{ b.since }}</p>
                    </div>
                    <a :href="`/app/report/${b.username}`" class="ml-auto shrink-0 text-sm text-ink-muted underline" :aria-label="`Report ${b.name}`">Report</a>
                    <button type="button" class="btn-secondary shrink-0" :disabled="busy !== null" :aria-label="`Unblock ${b.name}`" @click="unblock(b.id)">Unblock</button>
                </li>
            </ul>
            <p v-else class="text-ink-muted">You have not blocked anyone. To block a member, open their profile and choose "Block this member".</p>
        </section>
        <template #aside>
            <SettingsMenu />
            <InfoCard title="What blocking does"><p>While signed in, you and a blocked member cannot see each other's profile or find each other in search and member lists. We do not tell them. Anyone can still see a public profile without signing in.</p></InfoCard>
        </template>
    </AppLayout>
</template>
