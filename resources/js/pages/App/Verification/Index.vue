<script setup>
import { Link } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import EmptyState from '../../../components/EmptyState.vue';

defineProps({ requests: Array });
const tone = (s) => ({ approved: 'text-ok border-ok', rejected: 'text-bad border-bad', revoked: 'text-bad border-bad' })[s] ?? 'text-ink-muted border-line';
</script>

<template>
    <ProfileEditor tab="Verification">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-ink-muted">Verification confirms specific items on your profile, one at a time: an affiliation, a degree, an appointment. Each verified item shows its own badge saying exactly what was checked. Everything else stays marked as self-reported.</p>
            <Link href="/app/profile/verification/new" class="btn-primary">Verify an item</Link>
        </div>
        <ul class="space-y-3">
            <li v-for="r in requests" :key="r.ulid" class="card">
                <Link :href="`/app/profile/verification/${r.ulid}`" class="block">
                    <div v-for="(c, i) in r.claims" :key="i" class="flex flex-wrap items-start justify-between gap-2">
                        <div><p class="font-semibold">{{ c.summary }}</p><p class="text-xs text-ink-subtle">{{ c.type }}<span v-if="r.submitted_at"> · submitted {{ r.submitted_at }}</span></p>
                            <p v-if="c.badge" class="mt-1 text-xs text-ok">{{ c.badge }}</p></div>
                        <span class="rounded-full border px-2 py-0.5 text-xs" :class="tone(c.status)">{{ c.status_label }}</span>
                    </div>
                </Link>
            </li>
        </ul>
        <EmptyState v-if="!requests.length" art="check" text="You have not asked us to verify anything yet. Start with an item already on your profile."><Link href="/app/profile/edit/affiliations" class="btn-secondary">Go to my entries</Link></EmptyState>
        <template #aside>
            <InfoCard title="How a check works">
                <ol class="list-decimal space-y-1.5 pl-5"><li>You choose one item on your profile.</li><li>You confirm a work e-mail, ask the organization or upload documents.</li><li>The item gets a badge that says what was checked, how and when.</li></ol>
                <p><a href="/verification-policy" class="text-brand underline">How we verify</a></p>
                <p><a href="/independent-scholars" class="text-brand underline">No organization? Your ways to verify</a></p>
            </InfoCard>
            <InfoCard title="Your documents"><p>Encrypted, seen only by verification staff and deleted after the decision.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
