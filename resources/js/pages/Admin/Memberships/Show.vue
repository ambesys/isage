<script setup>
import { ask } from '../../../ask.js';
import { reactive } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ membership: Object, certificates: Array, history: Array, can: Object });
const form = useForm({ status: props.membership.allowed_next[0] ?? null, reason: '' });
const reasons = reactive({});
const certificate = async (replace) => {
    if (!replace || await ask('Replace the certificate?\nEvery copy of the current one will show "replaced".', 'Replace certificate', { danger: true })) router.post(`/admin/memberships/${props.membership.ulid}/certificate`, { replace }, { preserveScroll: true });
};
const revoke = (c) => router.post(`/admin/certificates/${c.ulid}/revoke`, { reason: reasons[c.ulid] || '' }, { preserveScroll: true });
</script>

<template>
    <AdminLayout :title="membership.public_id ?? 'Pending membership'">
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section class="card text-sm">
                <dl class="grid grid-cols-[9rem_1fr] gap-y-2">
                    <dt class="text-ink-subtle">Holder</dt><dd>{{ membership.holder }} ({{ membership.holder_type }}) <a v-if="membership.holder_ulid" :href="`/admin/members/${membership.holder_ulid}`" class="text-brand underline">member record</a></dd>
                    <dt class="text-ink-subtle">Category</dt><dd>{{ membership.category }}</dd>
                    <dt class="text-ink-subtle">Status</dt><dd class="font-semibold">{{ membership.status }}</dd>
                    <dt class="text-ink-subtle">Activated</dt><dd>{{ membership.activated_at ?? '—' }}</dd>
                    <dt class="text-ink-subtle">Name on /verify</dt><dd>{{ membership.public_name_on_verify ? 'shown' : 'withheld' }}</dd>
                    <dt class="text-ink-subtle">Verify page</dt><dd><a v-if="membership.verify_url" :href="membership.verify_url" class="break-all text-brand underline">{{ membership.verify_url }}</a></dd>
                </dl>
            </section>
            <section v-if="can.lifecycle && membership.allowed_next.length && !membership.is_self" class="card">
                <h2 class="text-lg font-semibold">Change status</h2>
                <form class="mt-3 space-y-3" @submit.prevent="form.put(`/admin/memberships/${membership.ulid}/status`, { preserveScroll: true, onSuccess: () => form.reset('reason') })">
                    <Field v-model="form.status" type="select" label="New status" :options="membership.allowed_next.map((s) => ({ value: s, label: s }))" :error="form.errors.status" />
                    <Field v-model="form.reason" type="textarea" label="Reason (shown to the member)" required :error="form.errors.reason" />
                    <button class="btn-primary" :disabled="form.processing">Apply</button>
                </form>
                <div v-if="membership.status === 'active'" class="mt-3 flex flex-wrap gap-2">
                    <button type="button" class="btn-secondary" @click="certificate(false)">Rebuild certificate (same ID)</button>
                    <button type="button" class="btn-secondary" @click="certificate(true)">Replace certificate (new ID)</button>
                </div>
            </section>
            <p v-else-if="membership.is_self" class="card text-sm text-warn">This is your own membership; another administrator must make changes.</p>
        </div>

        <section class="mt-8">
            <h2 class="text-xl font-semibold">Certificates</h2>
            <div class="mt-3 overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
                <table class="data-table">
                    <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">ID</th><th>Status</th><th>Issued</th><th>Printed name</th><th>Template v.</th><th></th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="c in certificates" :key="c.ulid">
                            <td class="p-3 whitespace-nowrap font-mono text-xs">{{ c.public_id }}</td><td>{{ c.status }}<span v-if="c.revoke_reason" class="text-xs text-ink-subtle"> ({{ c.revoke_reason }})</span></td>
                            <td>{{ c.issued_at }}</td><td>{{ c.name }}</td><td>{{ c.template_version }}</td>
                            <td class="p-2"><div v-if="c.status === 'valid' && can.revoke_certificate && !membership.is_self" class="flex gap-1">
                                <input v-model="reasons[c.ulid]" placeholder="Reason" aria-label="Revocation reason" class="w-40 rounded border border-line px-2 py-1 text-xs" />
                                <button type="button" class="btn-secondary text-bad" @click="revoke(c)">Revoke</button></div></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="mt-8">
            <h2 class="text-xl font-semibold">Status history</h2>
            <ul class="mt-3 space-y-1 text-sm">
                <li v-for="(h, i) in history" :key="i"><span class="text-ink-subtle">{{ h.at }}</span> · {{ h.from ?? '—' }} → <strong>{{ h.to }}</strong> · {{ h.reason_code }}<span v-if="h.reason">: {{ h.reason }}</span><span v-if="h.actor" class="text-ink-subtle"> (staff #{{ h.actor }})</span></li>
            </ul>
        </section>
    </AdminLayout>
</template>
