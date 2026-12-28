<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Pagination from '../../../components/Pagination.vue';
import NetworkTabs from '../../../components/NetworkTabs.vue';

const props = defineProps({ members: Object, followers: Object, organizations: Object });
const busy = ref(null);
const lists = [
    { key: 'members', title: 'Members you follow', gone: 'A profile you can no longer see', empty: 'You do not follow any members yet. Open a profile and choose "Follow".', remove: 'member' },
    { key: 'organizations', title: 'Organizations and journals you follow', gone: 'A page that is no longer public', empty: 'You do not follow any organizations yet. Open a page and choose "Follow".', remove: 'organization' },
    { key: 'followers', title: 'Your followers', gone: 'A member whose profile you cannot see', empty: 'Nobody follows you yet.' },
];
const unfollow = (kind, id) => router.delete(`/app/network/follow/${kind}/${id}`, { preserveScroll: true, onStart: () => { busy.value = id; }, onFinish: () => { busy.value = null; } });
</script>

<template>
    <AppLayout title="My network">
        <template #tabs><NetworkTabs /></template>
        <div class="space-y-6">
            <section v-for="l in lists" :key="l.key" class="card" :aria-labelledby="l.key">
                <h2 :id="l.key" class="text-xl font-semibold">{{ l.title }}<span v-if="props[l.key].total" class="font-sans text-base font-normal text-ink-subtle"> ({{ props[l.key].total.toLocaleString('en') }})</span></h2>
                <ul v-if="props[l.key].data.length" class="mt-2 divide-y divide-line">
                    <li v-for="p in props[l.key].data" :key="p.id" class="flex items-center justify-between gap-4 py-4 last:pb-0">
                        <div class="min-w-0 break-words">
                            <a v-if="p.name" :href="p.url" class="font-semibold text-brand underline">{{ p.name }}</a>
                            <p v-else class="text-ink-muted">{{ l.gone }}</p>
                            <p v-if="p.detail" class="line-clamp-2 text-sm text-ink-muted">{{ p.detail }}</p>
                        </div>
                        <button v-if="l.remove" type="button" class="btn-secondary shrink-0" :disabled="busy !== null" :aria-label="`Unfollow ${p.name ?? l.gone}`" @click="unfollow(l.remove, p.id)">Unfollow</button>
                    </li>
                </ul>
                <p v-else class="mt-2 text-ink-muted">{{ l.empty }}</p>
                <Pagination :links="props[l.key].links" />
            </section>
        </div>
        <template #aside>
            <InfoCard title="Who sees this?"><p>A member you follow can see that you follow them. Organizations cannot. Only you see these lists and numbers.</p></InfoCard>
            <InfoCard title="A follower you do not want?"><p>Block them on their profile. That also removes the follow.</p></InfoCard>
        </template>
    </AppLayout>
</template>
