<script setup>
import { ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import NetworkTabs from '../../../components/NetworkTabs.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ post: Object, replies: Object, email: String });
const busy = ref(false);
const answer = (r, how) => router.post(`/app/network/collaborations/replies/${r.id}/${how}`, {}, { preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
</script>

<template>
    <AppLayout title="My network">
        <template #tabs><NetworkTabs /></template>
        <section class="card" aria-labelledby="replies">
            <p class="text-sm"><Link href="/app/network/collaborations" class="text-brand underline">Your collaboration requests</Link></p>
            <h2 id="replies" class="mt-3 break-words text-xl font-semibold">Replies to "{{ props.post.title }}"</h2>
            <p v-if="props.post.returned" class="mt-2 text-sm text-warn">You can accept replies again after our staff accept your request.</p>
            <ul v-if="props.replies.data.length" class="mt-2 divide-y divide-line">
                <li v-for="r in props.replies.data" :key="r.id" class="space-y-3 break-words py-5 last:pb-0">
                    <template v-if="r.name">
                        <div>
                            <a :href="`/profile/${r.username}`" class="font-semibold text-brand underline">{{ r.name }}</a>
                            <p v-if="r.headline" class="text-sm text-ink-muted">{{ r.headline }}</p>
                            <p class="text-xs text-ink-subtle">{{ r.on }}</p>
                        </div>
                        <p class="max-w-reading whitespace-pre-line">{{ r.message }}</p>
                    </template>
                    <p v-else class="text-ink-muted">This member's profile is not available now.</p>
                    <p v-if="r.email" class="text-sm text-ok">Accepted. Write to <a :href="`mailto:${r.email}`" class="break-words underline">{{ r.email }}</a></p>
                    <p v-else-if="r.status !== 'sent'" class="text-sm text-ink-muted">{{ r.status === 'accepted' ? 'Accepted' : 'Declined' }}</p>
                    <div class="flex flex-wrap items-center gap-3">
                        <template v-if="r.status === 'sent'">
                            <button v-if="r.name && !props.post.returned" type="button" class="btn-primary" :disabled="busy" :aria-label="`Accept ${r.name}`" @click="answer(r, 'accept')">Accept and share e-mail addresses</button>
                            <button type="button" class="btn-secondary" :disabled="busy" :aria-label="`Decline ${r.name ?? 'this reply'}`" @click="answer(r, 'decline')">Decline</button>
                        </template>
                        <a v-if="r.name" :href="`/app/report/${r.username}?post=${r.id}`" class="text-sm text-ink-muted underline" :aria-label="`Report the reply from ${r.name}`">Report</a>
                    </div>
                </li>
            </ul>
            <p v-else class="mt-2 text-ink-muted">Nobody has replied yet.</p>
            <Pagination :links="props.replies.links" />
        </section>
        <template #aside>
            <InfoCard title="If you accept"><p>You see each other's e-mail address. Yours is <strong class="break-words">{{ props.email }}</strong>. You cannot take this back.</p></InfoCard>
            <InfoCard title="If you decline"><p>We tell them politely, without a reason. They cannot reply to this request again.</p></InfoCard>
            <InfoCard title="Found someone?"><p>Close your request, so that nobody else replies. You can still answer the replies you have.</p></InfoCard>
        </template>
    </AppLayout>
</template>
