<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import SettingsPage from '../../../components/SettingsPage.vue';
import { useUnsaved } from '../../../unsaved';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ preferences: Object, blocked: Array });
const form = useForm({ ...props.preferences });
useUnsaved(() => form.isDirty && !form.processing);
const busy = ref(null);
const unblock = (id) => router.delete(`/app/network/blocked/${id}`, { preserveScroll: true, onStart: () => { busy.value = id; }, onFinish: () => { busy.value = null; } });
</script>

<template>
    <SettingsPage tab="Privacy">
        <form class="card space-y-5" @submit.prevent="form.put('/app/settings/privacy', { preserveScroll: true })">
            <div class="space-y-2">
                <Field v-model="form.accepts_connection_requests" type="checkbox" label="Let other members ask to connect with me" />
                <p class="text-sm text-ink-muted">On by default. You decide about each request, and you can always ask others yourself.</p>
            </div>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>

        <section class="card mt-6" aria-labelledby="blocked">
            <h2 id="blocked" class="scroll-mt-24 text-xl font-semibold">Members you blocked</h2>
            <ul v-if="props.blocked.length" class="mt-2 divide-y divide-line">
                <li v-for="b in props.blocked" :key="b.id" class="flex items-center justify-between gap-4 py-4 last:pb-0">
                    <div class="min-w-0 break-words">
                        <p class="font-semibold">{{ b.name }}</p>
                        <p class="text-sm text-ink-muted">Blocked on {{ b.since }}</p>
                    </div>
                    <a :href="`/app/report/${b.username}`" class="ml-auto shrink-0 text-sm text-ink-muted underline" :aria-label="`Report ${b.name}`">Report</a>
                    <button type="button" class="btn-secondary shrink-0" :disabled="busy !== null" :aria-label="`Unblock ${b.name}`" @click="unblock(b.id)">Unblock</button>
                </li>
            </ul>
            <p v-else class="mt-2 text-ink-muted">You have not blocked anyone. To block a member, open their profile and choose "Block this member".</p>
        </section>
        <template #aside>
            <InfoCard title="Who sees your profile"><p>Sections, search engines, directories and the reviewer finder are under <Link href="/app/profile/visibility" class="text-brand underline">Edit profile → Visibility</Link>.</p></InfoCard>
            <InfoCard title="What blocking does"><p>While signed in, you and a blocked member cannot see each other's profile or find each other in search and member lists. We do not tell them. Anyone can still see a public profile without signing in.</p></InfoCard>
        </template>
    </SettingsPage>
</template>
