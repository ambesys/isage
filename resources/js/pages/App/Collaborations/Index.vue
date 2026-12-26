<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import NetworkTabs from '../../../components/NetworkTabs.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ posts: Object, hidden: Boolean });
const busy = ref(false);
const error = ref(null);
const states = { pending: 'Being checked by our staff', open: 'Online', closed: 'Closed', ended: 'Ended', returned: 'Needs a change' };
const base = '/app/network/collaborations';
const send = (method, url) => router.visit(url, { method, preserveScroll: true, onStart: () => { busy.value = true; error.value = null; }, onError: (e) => { error.value = e.post; }, onFinish: () => { busy.value = false; } });
const remove = (p) => confirm(`Delete "${p.title}"?`) && send('delete', `${base}/${p.id}`);
</script>

<template>
    <AppLayout title="My network">
        <NetworkTabs />
        <section class="card" aria-labelledby="mine">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="mine" class="text-xl font-semibold">Your collaboration requests</h2>
                <Link :href="`${base}/new`" class="btn-primary">Post a request</Link>
            </div>
            <p v-if="error" class="mt-3 text-sm text-bad" role="alert">{{ error }}</p>
            <p v-if="props.hidden && props.posts.total" class="mt-3 text-sm text-warn">Nobody sees your requests while your profile is private or hidden.</p>
            <ul v-if="props.posts.data.length" class="mt-2 divide-y divide-line">
                <li v-for="p in props.posts.data" :key="p.id" class="flex flex-wrap items-start justify-between gap-4 py-4 last:pb-0">
                    <div class="min-w-0 flex-1 basis-56 break-words">
                        <a v-if="p.url && !props.hidden" :href="p.url" class="font-semibold text-brand underline">{{ p.title }}</a>
                        <p v-else class="font-semibold">{{ p.title }}</p>
                        <p class="text-sm text-ink-muted">{{ p.type }}</p>
                        <p class="text-sm" :class="{ 'text-ok': p.state === 'open', 'text-warn': p.state === 'returned' }">{{ states[p.state] }}<template v-if="p.until"> until {{ p.until }}</template></p>
                        <p v-if="p.note" class="mt-1 whitespace-pre-line text-sm">{{ p.note }}</p>
                    </div>
                    <div class="flex shrink-0 flex-wrap gap-3">
                        <Link :href="`${base}/${p.id}/edit`" class="btn-secondary" :aria-label="`Edit ${p.title}`">Edit</Link>
                        <button v-if="p.state === 'open'" type="button" class="btn-secondary" :disabled="busy" :aria-label="`Close ${p.title}`" @click="send('post', `${base}/${p.id}/close`)">Close</button>
                        <button v-else-if="p.state === 'closed' || p.state === 'ended'" type="button" class="btn-secondary" :disabled="busy" :aria-label="`Open ${p.title} again`" @click="send('post', `${base}/${p.id}/reopen`)">Open again</button>
                        <button type="button" class="btn-secondary" :disabled="busy" :aria-label="`Delete ${p.title}`" @click="remove(p)">Delete</button>
                    </div>
                </li>
            </ul>
            <p v-else class="mt-2 text-ink-muted">You have not posted a request yet. Say what you are looking for, such as a co-author or a partner for a grant.</p>
            <Pagination :links="props.posts.links" />
        </section>
        <template #aside>
            <InfoCard title="Looking for someone else's request?"><p><a href="/collaborations" class="text-brand underline">Search all collaboration requests</a>.</p></InfoCard>
            <InfoCard title="Your first request"><p>Our staff check it before it appears. Later ones appear straight away.</p></InfoCard>
        </template>
    </AppLayout>
</template>
