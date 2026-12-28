<script setup>
import { reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ requests: Object });
const page = usePage();
const notes = reactive({});
const state = reactive({ busy: null, failed: null });

function send(r, action) {
    state.busy = r.ulid;
    router.post(`/admin/name-changes/${r.ulid}/${action}`, { note: notes[r.ulid] ?? '' }, {
        preserveScroll: true,
        onSuccess: () => (state.failed = null),
        onError: () => (state.failed = r.ulid),
        onFinish: () => (state.busy = null),
    });
}
</script>

<template>
    <AdminLayout title="Name changes">
        <p class="mb-6 max-w-reading text-sm text-ink-muted">The name is printed on the certificate and the card. Approve it only if it is clearly the same person, for example a spelling, a marriage or the same name in Latin letters. Decline a different person's name.</p>
        <ul v-if="requests.data.length" class="space-y-6">
            <li v-for="r in requests.data" :key="r.ulid" class="card break-words">
                <p class="eyebrow">Asked on {{ r.since }}</p>
                <dl class="mt-3 grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-xs text-ink-subtle">Now</dt><dd><a :href="`/admin/members/${r.member}`" class="text-lg text-brand underline">{{ r.from.name }}</a><span v-if="r.from.latin" class="block text-sm text-ink-muted">Latin letters: {{ r.from.latin }}</span></dd></div>
                    <div><dt class="text-xs text-ink-subtle">Requested</dt><dd><strong class="text-lg">{{ r.to.name }}</strong><span class="block text-sm text-ink-muted">Latin letters: {{ r.to.latin ?? 'none' }}</span></dd></div>
                </dl>
                <p class="mt-4 max-w-reading whitespace-pre-line text-sm">{{ r.reason }}</p>
                <div class="mt-4 space-y-1 border-t border-line pt-3 text-sm text-ink-muted">
                    <p>Member since {{ r.joined }}</p>
                    <p v-for="c in r.checked" :key="c">{{ c }}</p>
                    <p v-if="!r.checked.length">Nothing about this member has been verified yet.</p>
                    <p v-if="r.listed_as.length">Confirmed author, listed as {{ r.listed_as.join('; ') }}</p>
                    <p v-for="e in r.earlier" :key="e">Earlier change: {{ e }}</p>
                </div>
                <p v-if="r.own" class="mt-4 text-sm text-warn">This is your own request. Someone else must decide it.</p>
                <div v-else class="mt-4 max-w-reading space-y-3">
                    <Field v-model="notes[r.ulid]" type="textarea" label="Reason, if you decline (the member sees it)" :maxlength="1000" />
                    <div class="flex flex-wrap gap-3">
                        <button type="button" class="btn-primary" :disabled="state.busy === r.ulid" @click="send(r, 'approve')">Approve</button>
                        <button type="button" class="btn-secondary" :disabled="state.busy === r.ulid" @click="send(r, 'decline')">Decline</button>
                    </div>
                    <p v-if="state.failed === r.ulid" class="text-sm text-bad" role="alert">{{ Object.values(page.props.errors ?? {})[0] }}</p>
                </div>
            </li>
        </ul>
        <EmptyState v-else text="No name changes to check." />
        <Pagination :links="requests.links" />
    </AdminLayout>
</template>
