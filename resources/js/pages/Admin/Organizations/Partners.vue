<script setup>
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ show: String, counts: Object, offers: Object });
const tabs = [{ key: 'waiting', label: 'To check' }, { key: 'running', label: 'On the public list' }];
const open = ref(null); // `${ulid}:${action}`
const form = useForm({ connected: '', reason: '' });
const start = (o, action) => { form.reset(); form.clearErrors(); open.value = `${o.ulid}:${action}`; };
const send = (o, action) => form.post(`/admin/organizations/partners/${o.ulid}/${action}`, { preserveScroll: true, onSuccess: () => { open.value = null; } });
</script>

<template>
    <AdminLayout title="Partner journals">
        <nav aria-label="Offers" class="mb-4 flex flex-wrap gap-2 text-sm">
            <Link v-for="t in tabs" :key="t.key" :href="`/admin/organizations/partners?show=${t.key}`" class="rounded-md px-3 py-2" :class="show === t.key ? 'bg-brand text-white' : 'border border-line bg-paper'" :aria-current="show === t.key ? 'page' : undefined">{{ t.label }} ({{ counts[t.key] }})</Link>
        </nav>
        <p v-if="form.errors.offer" class="card mb-4 text-sm text-bad" role="alert">{{ form.errors.offer }}</p>
        <ul v-if="offers.data.length" class="space-y-4">
            <li v-for="o in offers.data" :key="o.ulid" class="card space-y-3 break-words">
                <div>
                    <p class="eyebrow">{{ o.type }}</p>
                    <h2 class="text-lg font-semibold"><a :href="o.public_url" class="text-brand underline">{{ o.organization }}</a>: {{ o.discount }}% off</h2>
                    <p class="text-sm text-ink-muted">Until {{ o.until }} · Sent {{ o.sent }} · {{ o.verified ? 'Organization verified' : 'Organization not verified' }}<template v-if="o.website"> · <a :href="o.website" rel="noopener nofollow" class="text-brand underline">Website</a></template></p>
                </div>
                <p class="max-w-reading">{{ o.applies_to }}</p>
                <p v-if="o.conditions" class="max-w-reading whitespace-pre-line text-sm"><strong>Conditions:</strong> {{ o.conditions }}</p>
                <p v-if="o.connected" class="text-sm">Shown as connected to the people who run the network.</p>
                <p v-if="o.own" class="text-sm text-ink-muted">You represent this organization, so another member of staff must decide.</p>
                <form v-else-if="open === `${o.ulid}:approve`" class="max-w-reading space-y-3" @submit.prevent="send(o, 'approve')">
                    <Field v-model="form.connected" type="select" label="Is it connected to the people who run the network?" required :options="[{ value: '', label: 'Choose' }, { value: '0', label: 'No' }, { value: '1', label: 'Yes, say so on the public list' }]" :error="form.errors.connected" help="For example, the owner or a member of staff owns it, works for it or is paid by it." />
                    <div class="flex flex-wrap gap-3"><button class="btn-primary" :disabled="form.processing">Approve</button><button type="button" class="btn-secondary" @click="open = null">Cancel</button></div>
                </form>
                <form v-else-if="open?.startsWith(o.ulid)" class="max-w-reading space-y-3" @submit.prevent="send(o, show === 'running' ? 'remove' : 'decline')">
                    <Field v-model="form.reason" type="textarea" label="Why?" required :maxlength="1000" :error="form.errors.reason" help="The organization reads this." />
                    <div class="flex flex-wrap gap-3"><button class="btn-primary" :disabled="form.processing">{{ show === 'running' ? 'Remove' : 'Decline' }}</button><button type="button" class="btn-secondary" @click="open = null">Cancel</button></div>
                </form>
                <div v-else class="flex flex-wrap gap-3">
                    <button v-if="show === 'waiting'" type="button" class="btn-primary" :aria-label="`Approve ${o.organization}`" @click="start(o, 'approve')">Approve</button>
                    <button type="button" class="btn-secondary" :aria-label="`${show === 'running' ? 'Remove' : 'Decline'} ${o.organization}`" @click="start(o, 'reason')">{{ show === 'running' ? 'Remove from the list' : 'Decline' }}</button>
                </div>
            </li>
        </ul>
        <EmptyState v-else :text="show === 'running' ? 'No partner journals yet.' : 'Nothing to check.'" />
        <Pagination :links="offers.links" />
    </AdminLayout>
</template>
