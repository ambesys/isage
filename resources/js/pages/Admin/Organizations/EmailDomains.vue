<script setup>
import { reactive } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ pending: Object, approved: Object });
const page = usePage();
const chosen = reactive({});
const state = reactive({ busy: null, failed: null });

function send(d, action, data = {}) {
    state.busy = d.ulid;
    router.post(`/admin/organizations/email-domains/${d.ulid}/${action}`, data, {
        preserveScroll: true,
        onSuccess: () => (state.failed = null),
        onError: () => (state.failed = d.ulid),
        onFinish: () => (state.busy = null),
    });
}
const pick = (d) => chosen[d.ulid] ?? (d.options.length === 1 ? d.options[0] : null);
</script>

<template>
    <AdminLayout title="E-mail domains">
        <p class="mb-6 text-sm"><Link href="/admin/organizations" class="text-brand underline">← Back to organizations</Link></p>
        <p class="mb-6 max-w-reading text-sm text-ink-muted">Members asked to confirm a work e-mail here, but ROR lists no matching domain. Open the website and check that the organization gives its staff addresses at this domain. An approval works for everyone there. It gives nobody control of the page.</p>
        <ul v-if="pending.data.length" class="space-y-6">
            <li v-for="d in pending.data" :key="d.ulid" class="card break-words">
                <p class="eyebrow">{{ d.waiting }} member(s) waiting · since {{ d.since }}</p>
                <h2 class="mt-1 text-xl font-semibold"><a v-if="d.public_url" :href="d.public_url" class="text-brand underline">{{ d.organization }}</a><span v-else>{{ d.organization }}</span></h2>
                <p class="mt-1 text-sm">{{ d.place }} · <a :href="d.website" rel="noopener noreferrer" target="_blank" class="text-brand underline">{{ d.website }}</a></p>
                <p v-if="d.others.length" class="mt-3 text-sm text-bad">Also on this domain: {{ d.others.join(', ') }}. Approve only the organization's own host name.</p>
                <fieldset class="mt-4 space-y-2 text-sm">
                    <legend class="font-semibold">Accept addresses at</legend>
                    <label v-for="o in d.options" :key="o" class="flex items-start gap-3"><input type="radio" class="mt-1" :name="d.ulid" :checked="pick(d) === o" @change="chosen[d.ulid] = o" /><span>{{ o }}</span></label>
                </fieldset>
                <div class="mt-4 flex flex-wrap gap-3">
                    <button type="button" class="btn-primary" :disabled="state.busy === d.ulid || !pick(d)" @click="send(d, 'approve', { domain: pick(d) })">Approve</button>
                    <button type="button" class="btn-secondary" :disabled="state.busy === d.ulid" @click="send(d, 'decline')">Decline</button>
                </div>
                <p v-if="state.failed === d.ulid" class="mt-3 text-sm text-bad" role="alert">{{ Object.values(page.props.errors ?? {})[0] }}</p>
            </li>
        </ul>
        <EmptyState v-else text="No e-mail domains to check." />
        <Pagination :links="pending.links" />

        <section v-if="approved.data.length" class="mt-12">
            <h2 class="text-xl font-semibold">Approved by our staff</h2>
            <ul class="card mt-4 divide-y divide-line text-sm">
                <li v-for="d in approved.data" :key="d.ulid" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <span class="min-w-0 break-words"><span class="font-semibold">{{ d.domain }}</span><br />{{ d.organization }} · {{ d.since }}</span>
                    <button type="button" class="btn-secondary" :disabled="state.busy === d.ulid" @click="send(d, 'withdraw')">Withdraw</button>
                    <p v-if="state.failed === d.ulid" class="w-full text-bad" role="alert">{{ Object.values(page.props.errors ?? {})[0] }}</p>
                </li>
            </ul>
            <Pagination :links="approved.links" />
        </section>
    </AdminLayout>
</template>
