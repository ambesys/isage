<script setup>
import { ask } from '../../../ask.js';
import { useForm } from '@inertiajs/vue3';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import { useUnsaved } from '../../../unsaved';

const props = defineProps({ workspace: Object, organization: Object, identifiers: Object, departments: Array, type: String, country: String, departmentKinds: Object });
const o = props.organization;
const base = `/app/org/${props.workspace.ulid}`;
const opt = { preserveScroll: true };
const details = useForm({
    short_name: o.short_name, description: o.description,
    region: o.region, city: o.city, website_url: o.website_url, public_email: o.public_email,
    address: o.address, established_year: o.established_year,
});
useUnsaved(() => details.isDirty && !details.processing);
const dept = useForm({ kind: 'department', name: '', description: '' });
const ident = useForm({ type: null, value: '' });
const logo = useForm({ logo: null });
function uploadLogo(e) { logo.logo = e.target.files[0]; logo.post(`${base}/logo`, { ...opt, forceFormData: true }); }
const removeIdent = async (i) => (await ask(`Remove ${i.label} ${i.value}?`, 'Remove', { danger: true })) && ident.delete(`${base}/identifiers/${i.ulid}`, opt);
const removeDept = async (d) => (await ask(`Remove ${d.name}?`, 'Remove', { danger: true })) && dept.delete(`${base}/departments/${d.ulid}`, opt);
</script>

<template>
    <OrgWorkspace :workspace="workspace" :tab="workspace.can_update ? 'Edit page' : 'Page details'">
        <p v-if="!workspace.can_update" class="mb-6 text-sm text-ink-muted">You can read these details but not change them.</p>

        <form class="form-card space-y-5" @submit.prevent="details.put(base, opt)">
            <h2 class="text-xl font-semibold">Organization details</h2>
            <div>
                <dl class="grid gap-4 text-sm sm:grid-cols-3">
                    <div v-for="[label, value] in [['Official name', o.official_name], ['Type', type], ['Country', country]]" :key="label" class="min-w-0 break-words"><dt class="text-ink-subtle">{{ label }}</dt><dd class="font-semibold">{{ value ?? 'None' }}</dd></div>
                </dl>
                <p class="mt-3 text-sm text-ink-muted">Badges on member profiles depend on these three details, so only our staff can change them. <a href="/contact" class="text-brand underline">Contact us</a> if one is wrong.</p>
            </div>
            <fieldset :disabled="!workspace.can_update" class="space-y-5">
                <Field v-model="details.short_name" label="Short name" :error="details.errors.short_name" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="details.region" label="Region" :error="details.errors.region" />
                    <Field v-model="details.city" label="City" :error="details.errors.city" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="details.website_url" type="url" label="Website" :error="details.errors.website_url" />
                    <Field v-model="details.public_email" type="email" label="Public contact e-mail" :error="details.errors.public_email" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="details.address" label="Address" :error="details.errors.address" />
                    <Field v-model="details.established_year" type="number" label="Year established" :error="details.errors.established_year" />
                </div>
                <Field v-model="details.description" type="textarea" label="Description" :error="details.errors.description" />
                <button v-if="workspace.can_update" class="btn-primary" :disabled="details.processing">Save details</button>
            </fieldset>
        </form>

        <section v-if="workspace.can_update" class="card mt-6">
            <h2 class="text-xl font-semibold">Logo</h2>
            <div class="mt-3 flex items-center gap-4">
                <img v-if="o.logo_url" :src="o.logo_url" alt="Current logo" class="h-16 w-16 rounded border border-line object-contain" />
                <label class="btn-secondary cursor-pointer">Upload logo<input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="uploadLogo" /></label>
            </div>
            <p v-if="logo.errors.logo" class="mt-2 text-sm text-bad">{{ logo.errors.logo }}</p>
        </section>

        <section class="card mt-6" aria-labelledby="identifiers">
            <h2 id="identifiers" class="text-xl font-semibold">Identifiers</h2>
            <p class="mt-2 max-w-reading text-sm text-ink-muted">Numbers this organization has in public registries. ROR IDs, ISSNs and LEIs belong to one organization, so our staff check them.</p>
            <ul v-if="identifiers.items.length" class="mt-3 divide-y divide-line text-sm">
                <li v-for="i in identifiers.items" :key="i.ulid" class="flex justify-between gap-4 py-2">
                    <span class="min-w-0 break-words"><strong>{{ i.label }}</strong> {{ i.value }}<br /><span class="text-xs text-ink-subtle">{{ i.state }}</span></span>
                    <button v-if="workspace.can_update && i.removable" type="button" class="shrink-0 text-bad underline" @click="removeIdent(i)">Remove</button>
                </li>
            </ul>
            <form v-if="workspace.can_update && Object.keys(identifiers.types).length" class="mt-4 grid gap-3 sm:grid-cols-[14rem_1fr_auto] sm:items-start" @submit.prevent="ident.post(`${base}/identifiers`, { ...opt, onSuccess: () => ident.reset() })">
                <Field v-model="ident.type" type="select" label="Type" :options="identifiers.types" :error="ident.errors.type" />
                <Field v-model="ident.value" label="ID or address" :maxlength="500" :help="identifiers.examples[ident.type] ? `For example: ${identifiers.examples[ident.type]}` : null" :error="ident.errors.value" />
                <button class="btn-secondary sm:mt-6" :disabled="ident.processing">Add</button>
            </form>
        </section>

        <section class="card mt-6">
            <h2 class="text-xl font-semibold">Faculties, departments &amp; units</h2>
            <ul v-if="departments.length" class="mt-3 divide-y divide-line text-sm">
                <li v-for="d in departments" :key="d.ulid" class="flex justify-between py-2">
                    <span><strong>{{ d.name }}</strong> <span class="text-ink-subtle">· {{ departmentKinds[d.kind] }}</span></span>
                    <button v-if="workspace.can_update" type="button" class="text-bad underline" @click="removeDept(d)">Remove</button>
                </li>
            </ul>
            <form v-if="workspace.can_update" class="mt-4 grid gap-3 sm:grid-cols-[10rem_1fr_auto] sm:items-end" @submit.prevent="dept.post(`${base}/departments`, { ...opt, onSuccess: () => dept.reset('name', 'description') })">
                <Field v-model="dept.kind" type="select" label="Kind" :options="departmentKinds" />
                <Field v-model="dept.name" label="Name" :error="dept.errors.name" />
                <button class="btn-secondary" :disabled="dept.processing">Add unit</button>
            </form>
        </section>
        <template #aside>
            <InfoCard title="Who sees this"><p>Visitors see these details on the public page. They do not see the address, or identifiers that wait for a check or were not accepted.</p></InfoCard>
            <InfoCard title="Name and certificate"><p>The certificate shows the official name. It updates the next time it is opened.</p></InfoCard>
        </template>
    </OrgWorkspace>
</template>
