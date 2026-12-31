<script setup>
import { ask } from '../../../ask.js';
import { reactive } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ identifiers: Object });
const page = usePage();
const reason = reactive({});
const state = reactive({ busy: null, failed: null, declining: null });

function send(i, action, data) {
    state.busy = i.ulid;
    router.post(`/admin/organizations/identifiers/${i.ulid}/${action}`, data, {
        preserveScroll: true,
        onSuccess: () => (state.failed = null),
        onError: () => (state.failed = i.ulid),
        onFinish: () => (state.busy = null),
    });
}
const records = reactive({});
async function look(i) {
    records[i.ulid] = { status: 'loading' };
    try {
        const res = await fetch(`/admin/organizations/identifiers/${i.ulid}/registry`, { headers: { Accept: 'application/json' } });
        records[i.ulid] = res.ok ? await res.json() : { status: 'unavailable' };
    } catch {
        records[i.ulid] = { status: 'unavailable' };
    }
}
const move = async (i) => (await ask(`Take ${i.value} from ${i.holder.name} and give it to ${i.organization.name}?`, 'Move it')) && send(i, 'approve', { move: true });
</script>

<template>
    <AdminLayout title="Review identifiers">
        <p class="mb-6 text-sm"><Link href="/admin/organizations" class="text-brand underline">← Back to organizations</Link></p>
        <p class="mb-6 max-w-reading text-sm text-ink-muted">Open the registry and compare the name, place and website. That a number exists does not show whose it is, so confirm it only when the record clearly describes this organization.</p>
        <ul v-if="identifiers.data.length" class="space-y-6">
            <li v-for="i in identifiers.data" :key="i.ulid" class="card">
                <p class="eyebrow">{{ i.type }} · added {{ i.since }}</p>
                <h2 class="mt-1 break-words text-xl font-semibold"><a :href="i.url" rel="noopener" target="_blank" class="text-brand underline">{{ i.value }}</a></h2>
                <p v-if="i.registry" class="mt-1 text-sm">In ROR: {{ i.registry }}</p>
                <div v-if="i.lookup" class="mt-1 text-sm" aria-live="polite">
                    <button v-if="!records[i.ulid]" type="button" class="text-brand underline" @click="look(i)">See what the registry says</button>
                    <p v-else-if="records[i.ulid].status === 'found'" class="break-words">In {{ records[i.ulid].source }}: <strong>{{ records[i.ulid].name }}</strong>{{ records[i.ulid].detail ? `, ${records[i.ulid].detail}` : '' }}</p>
                    <p v-else>{{ { loading: 'Looking it up…', not_found: 'The registry has no record of this number.' }[records[i.ulid].status] ?? 'The registry did not answer. Open the link above instead.' }}</p>
                </div>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div class="min-w-0 break-words">
                        <dt class="font-semibold">Added by</dt>
                        <dd><a v-if="i.organization.public_url" :href="i.organization.public_url" class="text-brand underline">{{ i.organization.name }}</a><span v-else>{{ i.organization.name }}</span><br />{{ i.organization.type }}, {{ i.organization.place }}<br />{{ i.organization.website ?? 'No website given' }}</dd>
                    </div>
                    <div v-if="i.holder" class="min-w-0 break-words">
                        <dt class="font-semibold text-bad">Already held by</dt>
                        <dd><a v-if="i.holder.public_url" :href="i.holder.public_url" class="text-brand underline">{{ i.holder.name }}</a><span v-else>{{ i.holder.name }}</span><br />{{ i.holder.type }}, {{ i.holder.place }}<br />{{ i.holder.claimed ? 'Claimed page' : 'Unclaimed page' }}</dd>
                    </div>
                </dl>
                <p v-if="i.holder && !i.movable" class="mt-4 text-sm text-ink-muted">These look like two pages for one organization. If they are, <Link :href="`/admin/organizations/${i.organization.ulid}/merge?into=${i.holder.ulid}`" class="text-brand underline">compare and merge them</Link>. A ROR ID cannot be moved on its own.</p>

                <form v-if="state.declining === i.ulid" class="mt-4 max-w-form space-y-3" @submit.prevent="send(i, 'reject', { reason: reason[i.ulid] })">
                    <Field v-model="reason[i.ulid]" type="textarea" label="Reason (the representatives will see it)" required :maxlength="500" help="Do not say who else holds the identifier." />
                    <div class="flex flex-wrap gap-3">
                        <button class="btn-primary" :disabled="state.busy === i.ulid || !reason[i.ulid]">Decline</button>
                        <button type="button" class="btn-secondary" @click="state.declining = null">Cancel</button>
                    </div>
                </form>
                <div v-else class="mt-4 flex flex-wrap gap-3">
                    <button v-if="!i.holder" type="button" class="btn-primary" :disabled="state.busy === i.ulid" @click="send(i, 'approve', {})">Confirm it belongs here</button>
                    <button v-else-if="i.movable" type="button" class="btn-primary" :disabled="state.busy === i.ulid" @click="move(i)">Move it to {{ i.organization.name }}</button>
                    <button type="button" class="btn-secondary" :disabled="state.busy === i.ulid" @click="state.declining = i.ulid">Decline…</button>
                </div>
                <p v-if="state.failed === i.ulid" class="mt-3 text-sm text-bad" role="alert">{{ Object.values(page.props.errors ?? {})[0] }}</p>
            </li>
        </ul>
        <EmptyState v-else text="No identifiers to check." />
        <Pagination :links="identifiers.links" />
    </AdminLayout>
</template>
