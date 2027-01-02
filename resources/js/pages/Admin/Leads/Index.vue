<script setup>
import { ask } from '../../../ask.js';
import { computed, reactive, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ leads: Object, filters: Object, sizes: Array, totals: Object, invitations: Object, keepMonths: Number });
const f = reactive({ q: props.filters.q ?? '', show: props.filters.show ?? '', size: props.leads.per_page });
const search = () => router.get('/admin/leads', { q: f.q || undefined, show: f.show || undefined, import: props.filters.import || undefined, per_page: f.size === props.sizes[0] ? undefined : f.size }, { preserveState: true });

// All of them on one page where possible, so that one tick selects everyone.
const neverUrl = computed(() => `/admin/leads?show=never&per_page=${props.sizes.find((n) => n >= props.invitations.never) ?? props.sizes.at(-1)}`);

const form = useForm({ leads: [] });
const ids = computed(() => props.leads.data.map((l) => l.ulid));
const all = computed({ get: () => ids.value.length > 0 && form.leads.length === ids.value.length, set: (on) => { form.leads = on ? [...ids.value] : []; } });
const remove = async () => {
    if (await ask(`Remove ${form.leads.length} from the list for good?\nThey cannot be added again.`, 'Remove', { danger: true })) form.post('/admin/leads/remove', { preserveScroll: true });
};
const invitable = computed(() => props.leads.data.filter((l) => l.can_invite && form.leads.includes(l.ulid)));
const invite = async () => {
    const n = invitable.value.length;
    const who = invitable.value.slice(0, 5).map((l) => l.email).join('\n') + (n > 5 ? `\nand ${n - 5} more` : '');
    const days = Math.ceil(n / props.invitations.per_day);
    const pace = days > 1 ? `\n\nAt most ${props.invitations.per_day} go out in 24 hours, so this takes about ${days} days.` : '';
    if (await ask(`Send an invitation to ${n === 1 ? '1 person' : `${n} people`}?\n${who}${pace}`, 'Send')) form.transform(() => ({ leads: invitable.value.map((l) => l.ulid) })).post('/admin/leads/invite', { preserveScroll: true, onSuccess: () => { form.leads = []; }, onFinish: () => form.transform((d) => d) });
};
const cancel = async () => { if (await ask('Cancel all invitations that are still waiting?', 'Cancel invitations', { no: 'Keep them' })) router.post('/admin/leads/invite/cancel', {}, { preserveScroll: true }); };
watch(() => ids.value.join(), () => { form.leads = []; });
</script>

<template>
    <AdminLayout title="Leads">
        <p class="mb-4 max-w-[720px] text-ink-muted">People we may invite to join. They are not members and appear nowhere on the site. We never invite anyone who has an account, and nobody gets more than {{ invitations.max }} invitations or two within {{ invitations.days }} days. We delete leads after {{ keepMonths }} months.</p>
        <p class="mb-6 text-sm">{{ totals.all.toLocaleString() }} leads · {{ totals.joined.toLocaleString() }} joined ({{ totals.after_invitation.toLocaleString() }} after an invitation) · {{ totals.no_mail.toLocaleString() }} cannot receive e-mail</p>

        <section v-if="invitations.missing.length" class="card mb-6 max-w-[720px] text-sm">
            <h2 class="text-lg font-semibold">Invitations cannot be sent yet</h2>
            <p class="mt-1 text-ink-muted">Still missing:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5"><li v-for="m in invitations.missing" :key="m">{{ m }}</li></ul>
            <p class="mt-3"><Link href="/admin/settings" class="text-brand underline">Settings</Link> · <Link href="/admin/emails/lead_invitation" class="text-brand underline">Edit the invitation e-mail</Link></p>
        </section>
        <p v-else class="mb-6 text-sm">Up to {{ invitations.per_day }} invitations go out in 24 hours, and up to {{ invitations.per_hour }} in an hour. <Link href="/admin/settings#invitations" class="text-brand underline">Change the limits</Link> · <Link href="/admin/emails/lead_invitation" class="text-brand underline">Edit the invitation e-mail</Link></p>
        <p class="mb-6 text-sm">{{ totals.by_members.toLocaleString() }} joined through a link that a member sent them. They are not on this list. <Link href="/admin/leads/by-members" class="text-brand underline">See who invited them</Link></p>
        <p v-if="invitations.never" class="mb-6 text-sm">{{ invitations.never.toLocaleString() }} never invited and not waiting. Nothing goes to them until you choose them here. <Link :href="neverUrl" class="text-brand underline">Show them</Link></p>
        <p v-if="invitations.waiting" class="mb-6 text-sm" role="status">{{ invitations.waiting.toLocaleString() }} waiting to be sent. <button type="button" class="text-brand underline" @click="cancel">Cancel them</button></p>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <form class="flex flex-wrap gap-2" @submit.prevent="search">
                <input v-model="f.q" type="search" placeholder="Name, e-mail or domain" aria-label="Search leads" class="w-64 rounded-md border border-line px-3 py-2 text-sm" />
                <select v-model="f.show" aria-label="Show" class="rounded-md border border-line px-3 py-2 text-sm">
                    <option value="">Everyone</option><option value="never">Never invited</option><option value="new">Not joined yet</option><option value="waiting">Waiting to be sent</option><option value="joined">Joined</option><option value="no_mail">Cannot receive e-mail</option>
                </select>
                <button class="btn-secondary">Search</button>
                <label class="flex items-center gap-2 text-sm">Per page
                    <select v-model.number="f.size" class="rounded-md border border-line px-3 py-2 text-sm" @change="search"><option v-for="n in sizes" :key="n" :value="n">{{ n.toLocaleString() }}</option></select>
                </label>
            </form>
            <Link href="/admin/leads/import" class="btn-primary">Add leads</Link>
            <button type="button" class="btn-primary disabled:opacity-50" :disabled="!invitable.length || invitations.missing.length > 0 || form.processing" @click="invite">Send invitation<template v-if="invitable.length"> ({{ invitable.length }})</template></button>
            <button type="button" class="btn-secondary disabled:opacity-50" :disabled="!form.leads.length || form.processing" @click="remove">Remove for good<template v-if="form.leads.length"> ({{ form.leads.length }})</template></button>
        </div>
        <p v-if="filters.import" class="mb-4 text-sm">Showing one import. <Link href="/admin/leads" class="text-brand underline">Show everyone</Link></p>

        <div v-if="leads.data.length" class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr>
                    <th class="w-10 p-3"><input v-model="all" type="checkbox" :indeterminate="form.leads.length > 0 && !all" aria-label="Select everyone on this page" /></th>
                    <th class="p-3">Person</th><th>Affiliation</th><th>Source</th><th>Added by</th><th>Invitations</th><th>Status</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="l in leads.data" :key="l.ulid" :class="form.leads.includes(l.ulid) && 'bg-paper-alt'">
                        <td class="p-3"><input v-model="form.leads" type="checkbox" :value="l.ulid" :aria-label="`Select ${l.email}`" /></td>
                        <td class="p-3"><span class="font-semibold">{{ l.email }}</span><div v-if="l.name" class="text-xs text-ink-subtle">{{ l.name }}</div></td>
                        <td>{{ l.affiliation ?? '—' }}<template v-if="l.country_code"> ({{ l.country_code }})</template></td>
                        <td>{{ l.source ?? '—' }}</td>
                        <td>{{ l.added_by ?? '—' }}<div class="text-xs text-ink-subtle">{{ l.added_at }}</div><div v-if="l.referred_by" class="text-xs">Referred by {{ l.referred_by }}</div></td>
                        <td>{{ l.invites_sent ? `${l.invites_sent} sent` : 'None' }}<div v-if="l.last_invited_at" class="text-xs text-ink-subtle">Last {{ l.last_invited_at }}</div><div v-if="l.waiting" class="text-xs">Waiting to be sent</div><div v-else-if="l.failed" class="text-xs text-bad">Last attempt failed</div></td>
                        <td><span v-if="l.status === 'joined'" class="text-ok">Joined</span><span v-else-if="l.has_account" class="text-ok">Has an account</span><span v-else-if="l.domain_check === 'no_mail'" class="text-warn">Cannot receive e-mail</span><span v-else>Not joined yet</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else text="No leads here."><Link href="/admin/leads/import" class="text-brand underline">Add leads</Link></EmptyState>
        <Pagination :links="leads.links" />
    </AdminLayout>
</template>
