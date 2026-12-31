<script setup>
import { ref, watch } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';
import OrgPicker from '../../../components/OrgPicker.vue';

const props = defineProps({ duplicate: Object, keep: Object, obstacle: String, swappable: Boolean });
const picked = ref({ ulid: null, ror_id: null, name: '' });
const form = useForm({ into: props.keep?.ulid ?? null, confirmed: false });
const url = (duplicate, keep) => `/admin/organizations/${duplicate}/merge${keep ? `?into=${keep}` : ''}`;

watch(picked, (o) => o?.ulid && router.get(url(props.duplicate.ulid, o.ulid)));

const rows = [
    ['Type', 'type'], ['Place', 'place'], ['Website', 'website'], ['Page', 'page'], ['ROR ID', 'ror'], ['Public ID', 'public_id'],
    ['Representatives', 'representatives'], ['Open requests', 'open_requests'], ['Entries on member profiles', 'profile_entries'],
];
</script>

<template>
    <AdminLayout title="Merge two pages">
        <p class="mb-6 text-sm"><Link href="/admin/organizations" class="text-brand underline">← Back to organizations</Link></p>
        <p class="mb-6 max-w-reading text-sm text-ink-muted">Use this when two pages describe the same organization. Compare the name, place and website first. A department or campus is not a duplicate.</p>

        <section v-if="!keep" class="form-card space-y-5">
            <h2 class="text-xl font-semibold">{{ duplicate.name }}</h2>
            <p class="text-sm text-ink-muted">This page will be removed. Which page should stay?</p>
            <OrgPicker v-model="picked" label="Page to keep" required must-choose />
            <p v-if="picked.ror_id" class="text-sm text-bad" role="alert">This organization has no page here yet, so there is nothing to merge into.</p>
        </section>

        <template v-else>
            <div class="grid gap-6 lg:grid-cols-2">
                <section v-for="[o, title] in [[keep, 'Stays'], [duplicate, 'Will be removed']]" :key="o.ulid" class="card min-w-0 break-words">
                    <p class="eyebrow">{{ title }}</p>
                    <h2 class="mt-1 text-xl font-semibold"><a v-if="o.public_url" :href="o.public_url" class="text-brand underline">{{ o.name }}</a><span v-else>{{ o.name }}</span></h2>
                    <dl class="mt-4 space-y-2 text-sm">
                        <div v-for="[label, key] in rows" :key="key"><dt class="text-ink-subtle">{{ label }}</dt><dd>{{ o[key] ?? 'None' }}</dd></div>
                    </dl>
                </section>
            </div>
            <div class="mt-4 flex flex-wrap gap-4 text-sm">
                <Link v-if="swappable" :href="url(keep.ulid, duplicate.ulid)" class="text-brand underline">Keep the other page instead</Link>
                <Link :href="url(duplicate.ulid)" class="text-brand underline">Choose another page to keep</Link>
            </div>

            <p v-if="obstacle" class="card mt-6 text-sm text-bad" role="alert">{{ obstacle }}</p>
            <form v-else class="form-card mt-6 space-y-5" @submit.prevent="form.post(url(duplicate.ulid))">
                <h2 class="text-xl font-semibold">What will happen</h2>
                <ul class="list-disc space-y-1.5 pl-5 text-sm">
                    <li>{{ keep.name }} keeps its own name, description, logo and details.</li>
                    <li>Representatives, open requests, identifiers, departments and entries on member profiles move to it.</li>
                    <li v-if="duplicate.representatives">The {{ duplicate.representatives }} representative(s) of the removed page can manage the page that stays, with the same role.</li>
                    <li v-if="duplicate.public_id && keep.public_id">The public ID {{ duplicate.public_id }} is closed and its certificate is withdrawn.</li>
                    <li v-else-if="duplicate.public_id">The public ID {{ duplicate.public_id }} moves to the page that stays.</li>
                    <li>The old address leads to the page that stays.</li>
                </ul>
                <p class="text-sm font-semibold">This cannot be undone.</p>
                <Field v-model="form.confirmed" type="checkbox" label="I checked that both pages describe the same organization." :error="form.errors.confirmed" />
                <p v-if="form.errors.merge" class="text-sm text-bad" role="alert">{{ form.errors.merge }}</p>
                <button class="btn-primary" :disabled="form.processing || !form.confirmed">Merge the pages</button>
            </form>
        </template>
    </AdminLayout>
</template>
