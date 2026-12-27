<script setup>
import { computed, reactive, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ leads: Object, filters: Object, totals: Object, keepMonths: Number });
const f = reactive({ q: props.filters.q ?? '', show: props.filters.show ?? '' });
const search = () => router.get('/admin/leads', { q: f.q || undefined, show: f.show || undefined, import: props.filters.import || undefined }, { preserveState: true });

const form = useForm({ leads: [] });
const ids = computed(() => props.leads.data.map((l) => l.ulid));
const all = computed({ get: () => ids.value.length > 0 && form.leads.length === ids.value.length, set: (on) => { form.leads = on ? [...ids.value] : []; } });
const remove = () => {
    if (confirm(`Remove ${form.leads.length} from the list for good? They cannot be added again.`)) form.post('/admin/leads/remove', { preserveScroll: true });
};
watch(() => ids.value.join(), () => { form.leads = []; });
</script>

<template>
    <AdminLayout title="Leads">
        <p class="mb-4 max-w-[720px] text-ink-muted">People we may invite to join. They are not members and appear nowhere on the site. Nothing is sent to them from here. We delete leads after {{ keepMonths }} months.</p>
        <p class="mb-6 text-sm">{{ totals.all.toLocaleString() }} leads · {{ totals.joined.toLocaleString() }} joined · {{ totals.no_mail.toLocaleString() }} cannot receive e-mail</p>

        <div class="mb-4 flex flex-wrap items-center gap-2">
            <form class="flex flex-wrap gap-2" @submit.prevent="search">
                <input v-model="f.q" type="search" placeholder="Name, e-mail or domain" aria-label="Search leads" class="w-64 rounded-md border border-line px-3 py-2 text-sm" />
                <select v-model="f.show" aria-label="Show" class="rounded-md border border-line px-3 py-2 text-sm">
                    <option value="">Everyone</option><option value="new">Not joined yet</option><option value="joined">Joined</option><option value="no_mail">Cannot receive e-mail</option>
                </select>
                <button class="btn-secondary">Search</button>
            </form>
            <Link href="/admin/leads/import" class="btn-primary">Add leads</Link>
            <button type="button" class="btn-secondary disabled:opacity-50" :disabled="!form.leads.length || form.processing" @click="remove">Remove for good<template v-if="form.leads.length"> ({{ form.leads.length }})</template></button>
        </div>
        <p v-if="filters.import" class="mb-4 text-sm">Showing one import. <Link href="/admin/leads" class="text-brand underline">Show everyone</Link></p>

        <div v-if="leads.data.length" class="overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr>
                    <th class="w-10 p-3"><input v-model="all" type="checkbox" :indeterminate="form.leads.length > 0 && !all" aria-label="Select everyone on this page" /></th>
                    <th class="p-3">Person</th><th>Affiliation</th><th>Source</th><th>Added by</th><th>Status</th>
                </tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="l in leads.data" :key="l.ulid" :class="form.leads.includes(l.ulid) && 'bg-paper-alt'">
                        <td class="p-3"><input v-model="form.leads" type="checkbox" :value="l.ulid" :aria-label="`Select ${l.email}`" /></td>
                        <td class="p-3"><span class="font-semibold">{{ l.email }}</span><div v-if="l.name" class="text-xs text-ink-subtle">{{ l.name }}</div></td>
                        <td>{{ l.affiliation ?? '—' }}<template v-if="l.country_code"> ({{ l.country_code }})</template></td>
                        <td>{{ l.source ?? '—' }}</td>
                        <td>{{ l.added_by ?? '—' }}<div class="text-xs text-ink-subtle">{{ l.added_at }}</div><div v-if="l.referred_by" class="text-xs">Referred by {{ l.referred_by }}</div></td>
                        <td><span v-if="l.status === 'joined'" class="text-ok">Joined</span><span v-else-if="l.domain_check === 'no_mail'" class="text-warn">Cannot receive e-mail</span><span v-else>Not joined yet</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <EmptyState v-else text="No leads here."><Link href="/admin/leads/import" class="text-brand underline">Add leads</Link></EmptyState>
        <Pagination :links="leads.links" />
    </AdminLayout>
</template>
