<script setup>
import { computed, reactive, ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Avatar from '../../../components/Avatar.vue';
import Field from '../../../components/Field.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ members: Object, filters: Object, statuses: Array, membershipStatuses: Array, actions: Array, deletionDays: Number });
const f = reactive({ q: props.filters.q ?? '', status: props.filters.status ?? '', membership: props.filters.membership ?? '' });
const search = () => router.get('/admin/members', { q: f.q || undefined, status: f.status || undefined, membership: f.membership || undefined }, { preserveState: true });

const ACTIONS = {
    suspend: { label: 'Suspend', reason: true, danger: true, help: 'They can sign in and appeal, but nobody else sees their profile.' },
    restore: { label: 'Restore', reason: true, help: 'Only suspended accounts are restored.' },
    remind: { label: 'Send verification e-mail again', help: 'Only accounts with an unverified e-mail address get one.' },
    delete: { label: 'Delete', reason: true, danger: true, help: `Accounts are deleted after ${props.deletionDays} days. Until then you or the member can cancel. After that it cannot be undone.` },
    spam: { label: 'Delete as spam', danger: true, help: 'For fake or spam accounts only. They are deleted now, get no e-mail and need no reason. This cannot be undone.' },
    keep: { label: 'Cancel deletion', help: 'Only accounts waiting for deletion are changed.' },
};
const form = useForm({ action: null, members: [], reason: '', confirm: false });
const selectable = computed(() => props.members.data.filter((m) => !m.is_self && m.status !== 'anonymized').map((m) => m.ulid));
const all = computed({
    get: () => selectable.value.length > 0 && form.members.length === selectable.value.length,
    set: (on) => { form.members = on ? [...selectable.value] : []; },
});
const some = computed(() => form.members.length > 0 && !all.value);
const chosen = computed(() => ACTIONS[form.action]);
const needsConfirm = computed(() => ['delete', 'spam'].includes(form.action));
const names = computed(() => props.members.data.filter((m) => form.members.includes(m.ulid)).map((m) => m.name).join(', '));
const count = computed(() => `${form.members.length} ${form.members.length === 1 ? 'member' : 'members'}`);
const errors = computed(() => Object.entries(form.errors).filter(([k]) => k !== 'reason' && k !== 'confirm').map(([, v]) => v));

const panel = ref(null);
const choose = (action) => { form.clearErrors(); form.action = action; form.confirm = false; };
const clear = () => { form.reset(); form.clearErrors(); };
const submit = () => form.post('/admin/members/bulk', { preserveScroll: true, onSuccess: clear });
// Another page or search shows other members: nobody stays ticked out of sight.
watch(() => props.members.data.map((m) => m.ulid).join(), clear);
watch(chosen, (c) => c && requestAnimationFrame(() => panel.value?.focus()));
</script>

<template>
    <AdminLayout title="Members">
        <p class="-mt-4 mb-6 text-sm text-ink-muted">People, with their accounts, IDs and certificates. Open a person to change them. Organizations have <Link href="/admin/memberships" class="text-brand underline">their own memberships</Link>.</p>
        <form class="mb-4 flex flex-wrap gap-2" @submit.prevent="search">
            <input v-model="f.q" type="search" placeholder="Name, username, e-mail, ID or certificate" aria-label="Search members" class="w-72 rounded-md border border-line px-3 py-2 text-sm" />
            <select v-model="f.status" aria-label="Status" class="rounded-md border border-line px-3 py-2 text-sm">
                <option value="">All accounts</option><option v-for="s in statuses" :key="s" :value="s">{{ s }}</option>
            </select>
            <select v-model="f.membership" aria-label="Membership status" class="rounded-md border border-line px-3 py-2 text-sm">
                <option value="">All memberships</option><option v-for="s in membershipStatuses" :key="s" :value="s">{{ s }}</option>
            </select>
            <button class="btn-secondary">Search</button>
        </form>

        <section v-if="actions.length" class="card sticky top-18 z-10 mb-4 max-h-[75vh] space-y-4 overflow-y-auto py-3" aria-label="Selected members">
            <div class="flex flex-wrap items-center gap-2">
                <p class="mr-2 text-sm font-semibold" role="status">{{ form.members.length ? `${count} selected` : 'Tick members to change them' }}</p>
                <button v-for="a in actions" :key="a" type="button" class="btn-secondary disabled:opacity-50" :disabled="!form.members.length" :aria-pressed="form.action === a" :class="form.action === a && 'ring-2 ring-brand'" @click="choose(a)">{{ ACTIONS[a].label }}</button>
                <button v-if="form.members.length" type="button" class="text-sm underline" @click="clear">Clear</button>
            </div>
            <form v-if="chosen && form.members.length" ref="panel" tabindex="-1" class="max-w-[640px] space-y-3 border-t border-line pt-4 outline-none" @submit.prevent="submit">
                <h2 class="text-lg font-semibold">{{ chosen.label }}: {{ count }}</h2>
                <p class="text-sm">{{ names }}</p>
                <p class="text-sm text-ink-muted">{{ chosen.help }}</p>
                <Field v-if="chosen.reason" v-model="form.reason" type="textarea" label="Reason (sent to each member and kept in the audit log)" required :maxlength="1000" :error="form.errors.reason" />
                <Field v-if="needsConfirm" v-model="form.confirm" type="checkbox" :label="form.action === 'spam' ? `Yes, permanently delete ${count} now` : `Yes, schedule ${count} for deletion`" :error="form.errors.confirm" />
                <p v-for="e in errors" :key="e" class="text-sm text-bad">{{ e }}</p>
                <button class="btn-primary" :class="chosen.danger && 'bg-bad'" :disabled="form.processing || (needsConfirm && !form.confirm)">{{ chosen.label }}</button>
            </form>
        </section>

        <div class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr>
                    <th v-if="actions.length" class="w-10 p-3"><input v-model="all" type="checkbox" :indeterminate="some" aria-label="Select everyone on this page" /></th>
                    <th class="p-3">Name</th><th>E-mail</th><th>Member ID</th><th>Membership</th><th>Account</th><th>Joined</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="m in members.data" :key="m.ulid" :class="form.members.includes(m.ulid) && 'bg-paper-alt'">
                        <td v-if="actions.length" class="p-3"><input v-if="selectable.includes(m.ulid)" v-model="form.members" type="checkbox" :value="m.ulid" :aria-label="`Select ${m.name}`" /></td>
                        <td class="p-3"><div class="flex items-center gap-3"><Avatar :name="m.name" :src="m.photo" /><div><Link :href="`/admin/members/${m.ulid}`" class="font-semibold text-brand underline">{{ m.name }}</Link><div class="text-xs text-ink-subtle">@{{ m.username }}<template v-if="m.is_self"> (you)</template></div></div></div></td>
                        <td>{{ m.email ?? '—' }} <span v-if="!m.verified" class="text-xs text-warn">(unverified)</span></td>
                        <td class="whitespace-nowrap font-mono text-xs">{{ m.membership ? m.membership.public_id ?? '(pending)' : '—' }}</td>
                        <td><template v-if="m.membership">{{ m.membership.status }} <span class="text-xs text-ink-subtle">{{ m.membership.category }}</span></template><template v-else>—</template></td>
                        <td>{{ m.status.replaceAll('_', ' ') }}</td>
                        <td>{{ m.joined }}</td>
                    </tr>
                    <tr v-if="!members.data.length"><td :colspan="actions.length ? 7 : 6" class="p-6 text-center text-ink-muted">No members found.</td></tr>
                </tbody>
            </table>
        </div>
        <Pagination :links="members.links" />
    </AdminLayout>
</template>
