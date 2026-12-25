<script setup>
import { reactive } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ proposals: Object, differences: Object });

const titles = {
    fields: 'ROR has new details, but this page was edited by hand',
    moved: 'Moved to the successor in ROR',
    successor: 'ROR retired this record: choose the successor',
    retired: 'ROR retired this record and names no successor',
};
const chosen = reactive({}); // proposal ulid → ROR ID, or list of fields
const state = reactive({ busy: null, failed: null });
const page = usePage();

function decide(p, data) {
    state.busy = p.ulid;
    router.post(`/admin/organizations/ror-updates/${p.ulid}`, data, {
        preserveScroll: true,
        onSuccess: () => (state.failed = null),
        onError: () => (state.failed = p.ulid),
        onFinish: () => (state.busy = null),
    });
}
const toggle = (p, field) => {
    const list = chosen[p.ulid] ?? [];
    chosen[p.ulid] = list.includes(field) ? list.filter((f) => f !== field) : [...list, field];
};
</script>

<template>
    <AdminLayout title="ROR updates">
        <p class="mb-6 text-sm"><Link href="/admin/organizations" class="text-brand underline">← Back to organizations</Link></p>
        <ul v-if="proposals.data.length" class="space-y-6">
            <li v-for="p in proposals.data" :key="p.ulid" class="card">
                <p class="eyebrow">{{ p.unanswered ? 'The representatives did not answer this ROR update' : titles[p.kind] }}</p>
                <h2 class="mt-1 text-xl font-semibold">
                    <a v-if="p.public_url" :href="p.public_url" class="text-brand underline">{{ p.organization }}</a><span v-else>{{ p.organization }}</span>
                </h2>
                <p class="mt-1 text-xs text-ink-subtle">{{ p.claimed ? 'Claimed page' : 'Unclaimed page' }} · since {{ p.since }}</p>

                <p v-if="p.from" class="mt-4 break-words text-sm">Retired: <a :href="p.from.id" rel="noopener" target="_blank" class="text-brand underline">{{ p.from.id }}</a> <span v-if="p.from.name">{{ p.from.name }}</span></p>
                <p v-if="p.to" class="mt-1 break-words text-sm">Now: <a :href="p.to.id" rel="noopener" target="_blank" class="text-brand underline">{{ p.to.id }}</a> {{ p.to.name }}<span v-if="p.to.place">, {{ p.to.place }}</span></p>

                <template v-if="p.kind === 'successor'">
                    <fieldset class="mt-4 space-y-2 text-sm">
                        <legend class="font-semibold">Successor</legend>
                        <label v-for="c in p.candidates" :key="c.id" class="flex items-start gap-3">
                            <input v-model="chosen[p.ulid]" type="radio" :name="p.ulid" :value="c.id" class="mt-1" :disabled="c.status !== 'active'" />
                            <span class="min-w-0 break-words">{{ c.name ?? 'Unknown' }}<span v-if="c.place">, {{ c.place }}</span><br /><a :href="c.id" rel="noopener" target="_blank" class="text-brand underline">{{ c.id }}</a><span v-if="c.status !== 'active'"> ({{ c.status }})</span></span>
                        </label>
                    </fieldset>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button type="button" class="btn-primary" :disabled="state.busy === p.ulid || !chosen[p.ulid]" @click="decide(p, { successor: chosen[p.ulid] })">Use this successor</button>
                        <button type="button" class="btn-secondary" :disabled="state.busy === p.ulid" @click="decide(p, { successor: null })">Keep the retired ROR ID</button>
                    </div>
                </template>

                <template v-else-if="p.kind === 'fields'">
                    <ul class="mt-4 space-y-3 text-sm">
                        <li v-for="f in p.fields" :key="f.field">
                            <label class="flex items-start gap-3">
                                <input type="checkbox" class="mt-1" :checked="(chosen[p.ulid] ?? []).includes(f.field)" @change="toggle(p, f.field)" />
                                <span class="min-w-0 break-words"><span class="font-semibold">{{ f.label }}</span><br />Now: {{ f.from || 'empty' }}<br />ROR: {{ f.to }}</span>
                            </label>
                        </li>
                    </ul>
                    <div class="mt-4 flex flex-wrap gap-3">
                        <button type="button" class="btn-primary" :disabled="state.busy === p.ulid || !(chosen[p.ulid] ?? []).length" @click="decide(p, { accept: chosen[p.ulid] })">Use the ticked details</button>
                        <button type="button" class="btn-secondary" :disabled="state.busy === p.ulid" @click="decide(p, { accept: [] })">Keep the page as it is</button>
                    </div>
                </template>

                <button v-else type="button" class="btn-secondary mt-4" :disabled="state.busy === p.ulid" @click="decide(p, {})">Mark as checked</button>
                <p v-if="state.failed === p.ulid" class="mt-3 text-sm text-bad" role="alert">{{ Object.values(page.props.errors ?? {})[0] }}</p>
            </li>
        </ul>
        <EmptyState v-else text="No ROR updates to review." />
        <Pagination :links="proposals.links" />

        <section v-if="differences.data.length" class="mt-12" aria-labelledby="differences">
            <h2 id="differences" class="text-xl font-semibold">Pages that differ from ROR</h2>
            <p class="mt-2 max-w-3xl text-sm text-ink-muted">Someone chose to keep these details. ROR's version is shown for comparison and only staff can see it.</p>
            <div class="mt-4 overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
                <table class="data-table">
                    <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">Organization</th><th>Detail</th><th>On the page</th><th>In ROR</th><th>Decided</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <template v-for="d in differences.data" :key="d.ulid">
                            <tr v-for="f in d.fields" :key="f.field">
                                <td class="p-3"><a v-if="d.public_url" :href="d.public_url" class="text-brand underline">{{ d.organization }}</a><span v-else>{{ d.organization }}</span></td>
                                <td>{{ f.label }}</td><td>{{ f.from || 'empty' }}</td><td>{{ f.to }}</td><td>{{ d.decided }}</td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <Pagination :links="differences.links" />
        </section>
    </AdminLayout>
</template>
