<script setup>
import { ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

defineProps({ bases: Object, imports: Array });
const METHODS = { file: 'CSV file', text: 'Pasted text', single: 'One person' };
const form = useForm({ method: 'file', label: '', basis: null, reason: '', confirmed: false, file: null, text: '', email: '', name: '', affiliation: '' });
const picker = ref(null);
const submit = () => form.post('/admin/leads/import', {
    preserveScroll: true,
    onSuccess: () => { form.reset('file', 'text', 'email', 'name', 'affiliation', 'confirmed'); if (picker.value) picker.value.value = ''; },
});
const undo = (i) => { if (confirm(`Undo "${i.label}"? This deletes its leads. People who joined or were already invited stay.`)) router.delete(`/admin/leads/imports/${i.ulid}`, { preserveScroll: true }); };
</script>

<template>
    <AdminLayout title="Add leads">
        <p class="mb-4"><Link href="/admin/leads" class="text-brand underline">All leads</Link></p>
        <div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <form class="card max-w-[640px] space-y-5" @submit.prevent="submit">
                <fieldset>
                    <legend class="text-sm font-medium">How</legend>
                    <div class="mt-2 flex flex-wrap gap-4 text-sm">
                        <label v-for="(label, key) in METHODS" :key="key" class="flex items-center gap-2"><input v-model="form.method" type="radio" name="method" :value="key" /> {{ label }}</label>
                    </div>
                </fieldset>

                <div v-if="form.method === 'file'" class="space-y-1">
                    <label for="lead-file" class="block text-sm font-medium">CSV file<span class="text-bad" aria-hidden="true"> *</span></label>
                    <input id="lead-file" ref="picker" type="file" accept=".csv,.txt" class="file-field" @change="form.file = $event.target.files[0] ?? null" />
                    <p class="text-xs text-ink-subtle">Up to 8 MB. The first line names the columns. Only "email" is needed.</p>
                    <p v-if="form.errors.file" class="text-sm text-bad">{{ form.errors.file }}</p>
                </div>
                <Field v-else-if="form.method === 'text'" v-model="form.text" type="textarea" label="Text" required help="Paste anything that contains e-mail addresses. We pick out the addresses, and names that stand directly before them." :error="form.errors.text" />
                <template v-else>
                    <Field v-model="form.email" type="email" label="E-mail" required :maxlength="254" :error="form.errors.email" />
                    <Field v-model="form.name" label="Name" :maxlength="160" :error="form.errors.name" />
                    <Field v-model="form.affiliation" label="Affiliation" :maxlength="190" :error="form.errors.affiliation" />
                </template>

                <Field v-model="form.label" label="Where they come from" required :maxlength="120" help="We tell them this if they ask. For example: “Newsletter sign-up form, March 2027”." :error="form.errors.label" />
                <Field v-model="form.basis" type="select" label="Why we may contact them" required :options="bases" :error="form.errors.basis" />
                <Field v-model="form.reason" label="Reason shown in the invitation" :maxlength="160" help="Ends the sentence “You get this e-mail because …”. For example: “you signed up for news at our conference in March 2027”. Blank: a general reason." :error="form.errors.reason" />
                <Field v-model="form.confirmed" type="checkbox" label="Every one of these people asked to hear from us. None of the addresses were bought, scraped or taken over from another organization." :error="form.errors.confirmed" />
                <button class="btn-primary" :disabled="form.processing">{{ form.processing ? 'Adding…' : 'Add leads' }}</button>
            </form>

            <aside class="card self-start text-sm">
                <h2 class="text-xl font-semibold">Left out automatically</h2>
                <ul class="mt-3 list-disc space-y-1.5 pl-5">
                    <li>Members, and people already in the list</li>
                    <li>Anyone you removed for good</li>
                    <li>Rows marked unsubscribed, bounced or inactive</li>
                    <li>Rows whose source says the address was scraped or bought</li>
                    <li>Invalid, misspelt, shared and throwaway addresses</li>
                </ul>
                <p class="mt-3 text-ink-muted">Shortly after the import, we also check whether each domain can receive e-mail. Whether a mailbox exists shows only when a message bounces.</p>
            </aside>
        </div>

        <h2 class="mb-3 mt-10 text-2xl font-semibold">Latest imports</h2>
        <p v-if="!imports.length" class="text-ink-muted">None yet.</p>
        <div v-else class="relative overflow-x-auto rounded-[var(--radius-card)] border border-line bg-paper">
            <table class="data-table">
                <thead class="bg-paper-alt text-left text-ink-subtle"><tr><th class="p-3">Source</th><th>Result</th><th>Added by</th><th>In the list</th><th><span class="sr-only">Undo</span></th></tr></thead>
                <tbody class="divide-y divide-line">
                    <tr v-for="i in imports" :key="i.ulid">
                        <td class="p-3"><Link :href="`/admin/leads?import=${i.ulid}`" class="font-semibold text-brand underline">{{ i.label }}</Link><div class="text-xs text-ink-subtle">{{ i.basis }}</div></td>
                        <td>{{ i.result }}</td>
                        <td>{{ i.added_by ?? '—' }}<div class="text-xs text-ink-subtle">{{ i.at }}</div></td>
                        <td>{{ i.left }}<template v-if="i.joined"> ({{ i.joined }} joined)</template></td>
                        <td><button type="button" class="text-sm underline" @click="undo(i)">Undo</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </AdminLayout>
</template>
