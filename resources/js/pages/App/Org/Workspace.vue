<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({
    organization: Object, rorUpdate: Object, identifiers: Object, departments: Array, representatives: Array, invitations: Array, myRole: String, can: Object,
    types: Array, countries: Object, departmentKinds: Object, roles: Array,
});
const o = props.organization;
const base = `/app/org/${o.ulid}`;
const details = useForm({
    official_name: o.official_name, short_name: o.short_name, organization_type_id: o.organization_type_id, description: o.description,
    country_code: o.country_code, region: o.region, city: o.city, website_url: o.website_url, public_email: o.public_email,
    address: o.address, established_year: o.established_year,
});
const ror = useForm({ accept: (props.rorUpdate?.fields ?? []).map((f) => f.field) });
const decideRor = (accept) => ror.transform(() => ({ accept })).post(`${base}/ror-updates/${props.rorUpdate.ulid}`, { ...opt, onSuccess: () => router.visit(base) });
const dept = useForm({ kind: 'department', name: '', description: '' });
const ident = useForm({ type: null, value: '' });
const removeIdent = (i) => confirm(`Remove ${i.label} ${i.value}?`) && ident.delete(`${base}/identifiers/${i.ulid}`, opt);
const rep = useForm({ email: '', role: 'editor' });
const logo = useForm({ logo: null });
const opt = { preserveScroll: true };
const typeOptions = props.types.map((t) => ({ value: t.id, label: t.name }));
function uploadLogo(e) { logo.logo = e.target.files[0]; logo.post(`${base}/logo`, { ...opt, forceFormData: true }); }
const removeDept = (d) => confirm(`Remove ${d.name}?`) && dept.delete(`${base}/departments/${d.ulid}`, opt);
const removeRep = (r) => confirm(r.is_me ? 'Leave this organization?' : `Remove ${r.name}?`) && rep.delete(`${base}/representatives/${r.id}`, opt);
</script>

<template>
    <AppLayout :title="o.official_name">
        <p v-if="!can.update" class="mb-6 text-sm text-ink-muted">You have read-only access to this workspace.</p>

        <section v-if="rorUpdate" class="form-card mb-6 border-brand" aria-labelledby="ror-update">
            <h2 id="ror-update" class="text-xl font-semibold">ROR update available</h2>
            <p class="mt-2 text-sm text-ink-muted">The public registry ROR has new details for this organization. Choose what to use. Anything you leave unticked stays as it is.</p>
            <ul class="mt-4 divide-y divide-line">
                <li v-for="f in rorUpdate.fields" :key="f.field" class="py-3">
                    <label class="flex items-start gap-3 text-sm">
                        <input v-model="ror.accept" type="checkbox" :value="f.field" class="mt-1" />
                        <span class="min-w-0 break-words"><span class="font-semibold">{{ f.label }}</span><br />Now: {{ f.from || 'empty' }}<br />ROR: {{ f.to }}</span>
                    </label>
                </li>
            </ul>
            <p v-if="ror.errors.proposal" class="mt-2 text-sm text-bad">{{ ror.errors.proposal }}</p>
            <div class="mt-4 flex flex-wrap gap-3">
                <button type="button" class="btn-primary" :disabled="ror.processing || !ror.accept.length" @click="decideRor(ror.accept)">Use the ticked details</button>
                <button type="button" class="btn-secondary" :disabled="ror.processing" @click="decideRor([])">Keep everything as it is</button>
            </div>
        </section>

        <form class="form-card space-y-5" @submit.prevent="details.put(base, opt)">
            <h2 class="text-xl font-semibold">Organization details</h2>
            <fieldset :disabled="!can.update" class="space-y-5">
                <Field v-model="details.official_name" label="Official name" required :error="details.errors.official_name" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="details.short_name" label="Short name" :error="details.errors.short_name" />
                    <Field v-model="details.organization_type_id" type="select" label="Type" :options="typeOptions" :error="details.errors.organization_type_id" />
                </div>
                <div class="grid gap-5 sm:grid-cols-3">
                    <Field v-model="details.country_code" type="select" label="Country" :options="countries" :error="details.errors.country_code" />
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
                <button v-if="can.update" class="btn-primary" :disabled="details.processing">Save details</button>
            </fieldset>
        </form>

        <section v-if="can.update" class="card mt-6">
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
                    <button v-if="can.update && i.removable" type="button" class="shrink-0 text-bad underline" @click="removeIdent(i)">Remove</button>
                </li>
            </ul>
            <form v-if="can.update && Object.keys(identifiers.types).length" class="mt-4 grid gap-3 sm:grid-cols-[14rem_1fr_auto] sm:items-start" @submit.prevent="ident.post(`${base}/identifiers`, { ...opt, onSuccess: () => ident.reset() })">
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
                    <button v-if="can.update" type="button" class="text-bad underline" @click="removeDept(d)">Remove</button>
                </li>
            </ul>
            <form v-if="can.update" class="mt-4 grid gap-3 sm:grid-cols-[10rem_1fr_auto] sm:items-end" @submit.prevent="dept.post(`${base}/departments`, { ...opt, onSuccess: () => dept.reset('name', 'description') })">
                <Field v-model="dept.kind" type="select" label="Kind" :options="departmentKinds" />
                <Field v-model="dept.name" label="Name" :error="dept.errors.name" />
                <button class="btn-secondary" :disabled="dept.processing">Add unit</button>
            </form>
        </section>

        <section class="card mt-6">
            <h2 class="text-xl font-semibold">Representatives</h2>
            <ul class="mt-3 divide-y divide-line text-sm">
                <li v-for="r in representatives" :key="r.id" class="flex justify-between py-2">
                    <span>{{ r.name }} <span class="text-ink-subtle">· {{ r.role }}</span><span v-if="r.is_me" class="text-ink-subtle"> (you)</span></span>
                    <button v-if="can.manageRepresentatives || r.is_me" type="button" class="text-bad underline" @click="removeRep(r)">{{ r.is_me ? 'Leave' : 'Remove' }}</button>
                </li>
            </ul>
            <p v-if="rep.errors.member" class="mt-2 text-sm text-bad">{{ rep.errors.member }}</p>
            <div v-if="invitations.length" class="mt-4">
                <h3 class="text-sm font-semibold">Pending invitations</h3>
                <ul class="mt-1 divide-y divide-line text-sm">
                    <li v-for="i in invitations" :key="i.ulid" class="flex justify-between py-2">
                        <span>{{ i.email }} <span class="text-ink-subtle">· {{ i.role }} · expires {{ i.expires_at }}</span></span>
                        <button type="button" class="text-bad underline" @click="rep.delete(`${base}/invitations/${i.ulid}`, opt)">Withdraw</button>
                    </li>
                </ul>
            </div>
            <form v-if="can.manageRepresentatives" class="mt-4 grid gap-3 sm:grid-cols-[1fr_10rem_auto] sm:items-end" @submit.prevent="rep.post(`${base}/representatives`, { ...opt, onSuccess: () => rep.reset('email') })">
                <Field v-model="rep.email" type="email" label="E-mail address to invite" :error="rep.errors.email || rep.errors.role" />
                <Field v-model="rep.role" type="select" label="Role" :options="roles" />
                <button class="btn-secondary" :disabled="rep.processing">Send invitation</button>
            </form>
            <p class="mt-3 text-xs text-ink-subtle">The person must accept while signed in with that e-mail address. Owners can invite any role; admins can invite editors and viewers.</p>
        </section>
        <template #aside>
            <section class="card">
                <h2 class="eyebrow">This organization</h2>
                <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm"><dt class="text-ink-subtle">Type</dt><dd>{{ o.type }}</dd><dt class="text-ink-subtle">Status</dt><dd>{{ o.status }}</dd><dt class="text-ink-subtle">Your role</dt><dd>{{ myRole }}</dd></dl>
            </section>
            <section class="card">
                <h2 class="eyebrow">Go to</h2>
                <ul class="mt-2 text-sm">
                    <li v-if="o.public_url"><a :href="o.public_url" class="block py-1 text-brand underline">View public page</a></li>
                    <li><Link :href="`/app/org/${o.ulid}/membership`" class="block py-1 text-brand underline">Membership &amp; certificate</Link></li>
                    <li v-if="myRole === 'owner' || myRole === 'admin'"><Link :href="`/app/org/${o.ulid}/affiliations`" class="block py-1 text-brand underline">Affiliation confirmations</Link></li>
                </ul>
            </section>
        </template>
    </AppLayout>
</template>
