<script setup>
import { reactive } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ reports: Object });
const page = usePage();
const notes = reactive({});
const state = reactive({ busy: null, failed: null });

function send(r, action) {
    state.busy = r.ulid;
    router.post(`/admin/publications/reports/${r.ulid}/${action}`, { note: notes[r.ulid] ?? '' }, {
        preserveScroll: true,
        onSuccess: () => (state.failed = null),
        onError: () => (state.failed = r.ulid),
        onFinish: () => (state.busy = null),
    });
}
</script>

<template>
    <AdminLayout title="Publication reports">
        <p class="mb-6 max-w-reading text-sm text-ink-muted">Members reported these problems. Your reason goes to the member who sent the report, or, if you hide an entry, to the member it is about. That member is never told who sent the report.</p>
        <ul v-if="reports.data.length" class="space-y-6">
            <li v-for="r in reports.data" :key="r.ulid" class="card break-words">
                <p class="eyebrow">{{ r.kind }} · {{ r.since }}</p>
                <h2 class="mt-1 text-xl font-semibold"><a v-if="r.link" :href="r.link" target="_blank" rel="noopener noreferrer" class="text-brand underline">{{ r.title }}</a><template v-else>{{ r.title }}</template></h2>
                <p v-if="!r.source" class="mt-1 text-sm text-ink-muted">It has no DOI. The member typed the details.</p>
                <p v-if="r.member" class="mt-2 text-sm">About <a :href="`/admin/members/${r.member.ulid}`" class="text-brand underline">{{ r.member.name }}</a>, listed as {{ r.member.listed_as }}</p>
                <p class="mt-3 max-w-reading whitespace-pre-line text-sm">{{ r.message }}</p>
                <p class="mt-1 text-xs text-ink-subtle">Sent by {{ r.reporter }}</p>
                <p v-if="r.conflict" class="mt-4 text-sm text-warn">{{ r.conflict }}</p>
                <div v-else class="mt-4 max-w-reading space-y-3">
                    <p v-if="r.member?.confirmed" class="text-sm text-warn">Staff confirmed this authorship. If that was wrong, revoke the verification first.</p>
                    <Field v-model="notes[r.ulid]" type="textarea" label="Reason" :maxlength="500" />
                    <div class="flex flex-wrap gap-3">
                        <button v-if="r.member ? !r.member.confirmed : !r.source" type="button" class="btn-primary" :disabled="state.busy === r.ulid" @click="send(r, 'hide')">Hide this entry</button>
                        <button v-if="!r.member && r.source" type="button" class="btn-primary" :disabled="state.busy === r.ulid" @click="send(r, 'refresh')">Update from {{ r.source }}</button>
                        <button type="button" class="btn-secondary" :disabled="state.busy === r.ulid" @click="send(r, 'dismiss')">No change needed</button>
                    </div>
                    <p v-if="state.failed === r.ulid" class="text-sm text-bad" role="alert">{{ Object.values(page.props.errors ?? {})[0] }}</p>
                </div>
            </li>
        </ul>
        <EmptyState v-else text="No open reports." />
        <Pagination :links="reports.links" />
    </AdminLayout>
</template>
