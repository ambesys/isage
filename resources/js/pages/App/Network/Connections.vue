<script setup>
import { ask } from '../../../ask.js';
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Pagination from '../../../components/Pagination.vue';
import NetworkTabs from '../../../components/NetworkTabs.vue';

const props = defineProps({ received: Object, sent: Object, connections: Object, waitDays: Number });
const busy = ref(false);
const lists = [
    { key: 'received', title: 'Requests to answer', gone: 'A member whose profile you cannot see', empty: 'No requests to answer.', when: 'Asked' },
    { key: 'connections', title: 'Your connections', gone: 'A profile you can no longer see', empty: 'You have no connections yet. Open a profile and choose "Connect".', when: 'Connected' },
    { key: 'sent', title: 'Requests you sent', gone: 'A profile you can no longer see', empty: 'No requests are waiting for an answer.', when: 'Asked' },
];
const send = (method, url) => router.visit(`/app/network/${url}`, { method, preserveScroll: true, onStart: () => { busy.value = true; }, onFinish: () => { busy.value = false; } });
const remove = async (p) => (await ask(`Remove ${p.name ?? 'this member'} from your connections?`, 'Remove', { danger: true })) && send('delete', `connections/${p.id}`);
</script>

<template>
    <AppLayout title="My network">
        <template #tabs><NetworkTabs /></template>
        <div class="space-y-6">
            <section v-for="l in lists" :key="l.key" class="card" :aria-labelledby="l.key">
                <h2 :id="l.key" class="text-xl font-semibold">{{ l.title }}<span v-if="props[l.key].total" class="font-sans text-base font-normal text-ink-subtle"> ({{ props[l.key].total.toLocaleString('en') }})</span></h2>
                <ul v-if="props[l.key].data.length" class="mt-2 divide-y divide-line">
                    <li v-for="p in props[l.key].data" :key="p.id" class="flex flex-wrap items-center justify-between gap-4 py-4 last:pb-0">
                        <div class="min-w-0 flex-1 basis-56 break-words">
                            <a v-if="p.name" :href="p.url" class="font-semibold text-brand underline">{{ p.name }}</a>
                            <p v-else class="text-ink-muted">{{ l.gone }}</p>
                            <p v-if="p.detail" class="line-clamp-2 text-sm text-ink-muted">{{ p.detail }}</p>
                            <p v-if="p.reason" class="text-sm">{{ p.reason }}</p>
                            <p class="text-xs text-ink-subtle">{{ l.when }} {{ p.date }}</p>
                        </div>
                        <div class="flex shrink-0 gap-3">
                            <template v-if="l.key === 'received'">
                                <button v-if="p.name" type="button" class="btn-primary" :disabled="busy" :aria-label="`Accept ${p.name}`" @click="send('post', `requests/${p.id}/accept`)">Accept</button>
                                <button type="button" class="btn-secondary" :disabled="busy" :aria-label="`Decline ${p.name ?? l.gone}`" @click="send('post', `requests/${p.id}/decline`)">Decline</button>
                            </template>
                            <button v-else-if="l.key === 'sent'" type="button" class="btn-secondary" :disabled="busy" :aria-label="`Withdraw your request to ${p.name ?? l.gone}`" @click="send('delete', `requests/${p.id}`)">Withdraw</button>
                            <button v-else type="button" class="btn-secondary" :disabled="busy" :aria-label="`Remove ${p.name ?? l.gone}`" @click="remove(p)">Remove</button>
                        </div>
                    </li>
                </ul>
                <p v-else class="mt-2 text-ink-muted">{{ l.empty }}</p>
                <Pagination :links="props[l.key].links" />
            </section>
        </div>
        <template #aside>
            <InfoCard title="Good to know">
                <p>Connections see the profile sections you show to "Connections only". Only you see these lists and numbers.</p>
                <p class="mt-2">If you decline or remove someone, we do not tell them. Requests end after {{ props.waitDays }} days.</p>
            </InfoCard>
            <InfoCard title="No more requests?"><p>You can turn them off under <a href="/app/settings/privacy" class="text-brand underline">Privacy</a>.</p></InfoCard>
        </template>
    </AppLayout>
</template>
