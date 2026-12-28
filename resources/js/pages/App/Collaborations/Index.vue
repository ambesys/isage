<script setup>
import { ask } from '../../../ask.js';
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import DirectoryLink from '../../../components/DirectoryLink.vue';
import InfoCard from '../../../components/InfoCard.vue';
import NetworkTabs from '../../../components/NetworkTabs.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ posts: Object, sent: Object, hidden: Boolean });
const busy = ref(false);
const error = ref(null);
const states = { pending: 'Being checked by our staff', open: 'Online', closed: 'Closed', ended: 'Ended', returned: 'Needs a change' };
const answers = { sent: 'Waiting for an answer', accepted: 'Accepted', declined: 'The author decided not to go ahead', withdrawn: 'Withdrawn' };
const base = '/app/network/collaborations';
const send = (method, url) => router.visit(url, { method, preserveScroll: true, onStart: () => { busy.value = true; error.value = null; }, onError: (e) => { error.value = e.post; }, onFinish: () => { busy.value = false; } });
const withdraw = async (r) => (await ask('Withdraw your reply?\nYou cannot reply to this request again.', 'Withdraw', { danger: true })) && send('delete', `${base}/replies/${r.id}`);
const remove = async (p) => (await ask(p.replies ? `Delete "${p.title}" and its replies?\nYou will no longer see addresses you got through it.` : `Delete "${p.title}"?`, 'Delete', { danger: true })) && send('delete', `${base}/${p.id}`);
</script>

<template>
    <AppLayout title="My network">
        <template #tabs><NetworkTabs /></template>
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
                        <p v-if="p.replies" class="text-sm"><Link :href="`${base}/${p.id}/replies`" class="text-brand underline">{{ p.replies }} {{ p.replies === 1 ? 'reply' : 'replies' }}<template v-if="p.unanswered"> ({{ p.unanswered }} to answer)</template></Link></p>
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
        <section v-if="props.sent.total" class="card mt-6" aria-labelledby="sent">
            <h2 id="sent" class="text-xl font-semibold">Your replies to others</h2>
            <ul class="mt-2 divide-y divide-line">
                <li v-for="r in props.sent.data" :key="r.id" class="flex flex-wrap items-start justify-between gap-4 py-4 last:pb-0">
                    <div class="min-w-0 flex-1 basis-56 break-words">
                        <p class="font-semibold">{{ r.title }}</p>
                        <p v-if="r.author" class="text-sm text-ink-muted">By <a :href="r.url" class="text-brand underline">{{ r.author }}</a></p>
                        <p v-else class="text-sm text-ink-muted">The author's profile is not available now.</p>
                        <p class="text-sm" :class="{ 'text-ok': r.status === 'accepted' }">{{ answers[r.status] }}<template v-if="r.email">. Write to <a :href="`mailto:${r.email}`" class="break-words underline">{{ r.email }}</a></template></p>
                        <details class="mt-1 text-sm"><summary class="cursor-pointer text-brand underline">Your message</summary><p class="mt-1 whitespace-pre-line">{{ r.message }}</p></details>
                    </div>
                    <button v-if="r.status === 'sent'" type="button" class="btn-secondary" :disabled="busy" :aria-label="`Withdraw your reply to ${r.title}`" @click="withdraw(r)">Withdraw</button>
                </li>
            </ul>
            <Pagination :links="props.sent.links" />
        </section>
        <template #aside>
            <InfoCard title="Looking for someone else's request?"><p><DirectoryLink to="/collaborations">Search all collaboration requests</DirectoryLink>.</p></InfoCard>
            <InfoCard title="Your first request"><p>Our staff check it before it appears. Later ones appear straight away.</p></InfoCard>
        </template>
    </AppLayout>
</template>
