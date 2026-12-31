<script setup>
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import EmptyState from '../../components/EmptyState.vue';
import Field from '../../components/Field.vue';
import Pagination from '../../components/Pagination.vue';

defineProps({ show: String, counts: Object, open: Boolean, switchedOn: Boolean, payments: Object });
const tabs = [{ key: 'reported', label: 'To check' }, { key: 'running', label: 'Supporters' }];
const asking = ref(null);
const form = useForm({ reason: '' });
const start = (p) => { form.reset(); form.clearErrors(); asking.value = p.ulid; };
const send = (p, action) => form.post(`/admin/supporters/${p.ulid}/${action}`, { preserveScroll: true, onSuccess: () => { asking.value = null; } });
const add = useForm({ member_id: '', plan: 'year', reference: '' });
</script>

<template>
    <AdminLayout title="Supporters">
        <p class="card mb-4 text-sm">{{ open ? 'The supporter page is open.' : switchedOn ? 'Switched on, but closed until at least one partner journal is on the public list.' : 'The supporter page is closed. Switch it on in the settings.' }} <a href="/supporters" class="text-brand underline">See the page</a></p>
        <nav aria-label="Payments" class="mb-4 flex flex-wrap gap-2 text-sm">
            <Link v-for="t in tabs" :key="t.key" :href="`/admin/supporters?show=${t.key}`" class="rounded-md px-3 py-2" :class="show === t.key ? 'bg-brand text-white' : 'border border-line bg-paper'" :aria-current="show === t.key ? 'page' : undefined">{{ t.label }} ({{ counts[t.key] }})</Link>
        </nav>
        <p v-if="form.errors.payment" class="card mb-4 text-sm text-bad" role="alert">{{ form.errors.payment }}</p>
        <ul v-if="payments.data.length" class="space-y-4">
            <li v-for="p in payments.data" :key="p.ulid" class="card space-y-3 break-words">
                <div>
                    <h2 class="text-lg font-semibold"><Link :href="`/admin/members/${p.member}`" class="text-brand underline">{{ p.name }}</Link>: {{ p.plan }}, US${{ p.price }}</h2>
                    <p class="text-sm">PayPal transaction <span class="select-all font-mono">{{ p.reference }}</span></p>
                    <p class="text-sm text-ink-muted">Sent {{ p.on }}<template v-if="show === 'running'"> · {{ p.until ? `Until ${p.until}` : 'No end date' }} · {{ p.checked ? `Code first checked by a journal on ${p.checked}` : 'No journal has checked the code yet' }}</template></p>
                </div>
                <p v-if="p.own" class="text-sm text-ink-muted">This is your own payment, so another member of staff must decide.</p>
                <form v-else-if="asking === p.ulid" class="max-w-reading space-y-3" @submit.prevent="send(p, show === 'running' ? 'end' : 'decline')">
                    <Field v-model="form.reason" type="textarea" label="Why?" required :maxlength="500" :error="form.errors.reason" help="The member reads this." />
                    <div class="flex flex-wrap gap-3"><button class="btn-primary" :disabled="form.processing">{{ show === 'running' ? 'End' : 'Decline' }}</button><button type="button" class="btn-secondary" @click="asking = null">Cancel</button></div>
                </form>
                <template v-else>
                    <p v-if="show === 'reported'" class="text-sm">Confirm only after you see this transaction and amount in your PayPal account.</p>
                    <div class="flex flex-wrap gap-3">
                        <button v-if="show === 'reported'" type="button" class="btn-primary" :disabled="form.processing" :aria-label="`Confirm the payment of ${p.name}`" @click="send(p, 'confirm')">Payment received</button>
                        <button type="button" class="btn-secondary" :aria-label="`${show === 'running' ? 'End the support' : 'Decline the payment'} of ${p.name}`" @click="start(p)">{{ show === 'running' ? 'End, for example after a refund' : 'Decline' }}</button>
                    </div>
                </template>
            </li>
        </ul>
        <EmptyState v-else :text="show === 'running' ? 'No supporters yet.' : 'Nothing to check.'" />
        <Pagination :links="payments.links" />
        <section class="card mt-8" aria-labelledby="add-h">
            <h2 id="add-h" class="text-lg font-semibold">Add a supporter</h2>
            <p class="mt-1 text-sm text-ink-muted">For a member who paid but could not enter the transaction ID.</p>
            <form class="mt-4 max-w-form space-y-4" @submit.prevent="add.post('/admin/supporters', { preserveScroll: true, onSuccess: () => add.reset() })">
                <Field v-model="add.member_id" label="Member ID" required :maxlength="40" :error="add.errors.member_id" />
                <Field v-model="add.plan" type="select" label="Paid for" required :options="[{ value: 'year', label: 'One year' }, { value: 'life', label: 'Life' }]" :error="add.errors.plan" />
                <Field v-model="add.reference" label="PayPal transaction ID" required :maxlength="20" :error="add.errors.reference || add.errors.payment" />
                <button class="btn-primary" :disabled="add.processing">Add</button>
            </form>
        </section>
    </AdminLayout>
</template>
