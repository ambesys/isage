<script setup>
import { reactive } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Avatar from '../../../components/Avatar.vue';
import Pagination from '../../../components/Pagination.vue';
import VerificationList from '../../../components/VerificationList.vue';

const props = defineProps({ members: Object, filters: Object, kinds: Object });
const f = reactive({ status: props.filters.status ?? 'open', kind: props.filters.kind ?? '', assigned: props.filters.assigned ?? '', q: props.filters.q ?? '' });
const apply = () => router.get('/admin/verification', { status: f.status, kind: f.kind || undefined, assigned: f.assigned || undefined, q: f.q || undefined }, { preserveState: true });
</script>

<template>
    <AdminLayout title="Verification queue">
        <form class="mb-4 flex flex-wrap gap-2" @submit.prevent="apply">
            <label class="sr-only" for="fq">Member's name</label>
            <input id="fq" v-model="f.q" type="search" placeholder="Member's name" class="rounded-md border border-line bg-paper px-3 py-2 text-sm" />
            <label class="sr-only" for="fs">Status</label>
            <select id="fs" v-model="f.status" class="rounded-md border border-line px-3 py-2 text-sm">
                <option value="open">Open</option><option value="submitted">Submitted</option><option value="under_review">Under review</option>
                <option value="more_info_requested">Waiting for member</option><option value="decided">Decided</option><option value="withdrawn">Withdrawn</option><option value="all">All</option>
            </select>
            <label class="sr-only" for="fk">Kind</label>
            <select id="fk" v-model="f.kind" class="rounded-md border border-line px-3 py-2 text-sm"><option value="">All kinds</option><option v-for="(label, k) in kinds" :key="k" :value="k">{{ label }}</option></select>
            <label class="sr-only" for="fa">Assignment</label>
            <select id="fa" v-model="f.assigned" class="rounded-md border border-line px-3 py-2 text-sm"><option value="">Anyone</option><option value="me">Assigned to me</option><option value="none">Unassigned</option></select>
            <button class="btn-secondary">Filter</button>
            <Link href="/admin/verification/reason-codes" class="ml-auto self-center text-sm text-brand underline">Reason codes</Link>
        </form>
        <div class="space-y-4">
            <section v-for="m in members.data" :key="m.ulid" class="card p-0">
                <header class="flex flex-wrap items-center gap-3 border-b border-line px-3 py-3">
                    <Avatar :name="m.name" :src="m.photo" />
                    <h2 class="min-w-0 break-words font-sans text-base font-semibold"><Link :href="`/admin/members/${m.ulid}`" class="text-brand underline">{{ m.name }}</Link></h2>
                    <p class="ml-auto text-sm text-ink-muted">{{ m.requests.length }} {{ m.requests.length === 1 ? 'request' : 'requests' }}<Link v-if="m.others" :href="`/admin/members/${m.ulid}#verifications`" class="ml-2 text-brand underline">{{ m.others }} more on their page</Link></p>
                </header>
                <VerificationList :requests="m.requests" />
            </section>
        </div>
        <p v-if="!members.data.length" class="card mt-4 text-sm text-ink-muted">Nothing here.</p>
        <Pagination :links="members.links" />
    </AdminLayout>
</template>
