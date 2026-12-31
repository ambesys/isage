<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import BrandImages from '../../components/BrandImages.vue';
import Field from '../../components/Field.vue';
import SignatureUpload from '../../components/SignatureUpload.vue';

const props = defineProps({ groups: Object, assets: Object, uploaded: Array, secrets: Object, signature: String, canBrand: Boolean });
const values = {};
Object.values(props.groups).flat().forEach((s) => (values[s.key] = s.value));
const form = useForm({ values });
// One rejected value stops the whole save, and its field may be far above the button. So say it at the button too.
const problems = computed(() => Object.values(props.groups).flat()
    .map((s) => ({ key: s.key, label: s.label, message: form.errors[`values.${s.key}`] || form.errors[s.key] }))
    .filter((p) => p.message));
const groupTitles = { brand: 'Brand identity', social: 'Social links', announcement: 'Announcement', contact: 'Contact', email: 'E-mail sender', membership: 'Membership', verification: 'Verification', attention: 'Late after', privacy: 'Privacy', seo: 'Search engines', registration: 'Sign-ups', invitations: 'Invitations', features: 'Services', partners: 'Partner journals', supporters: 'Supporting membership', directories: 'Lists that are open', search: 'Directories and topics', policy: 'Policy', home: 'Homepage' };
const inputType = { int: 'number', email: 'email', url: 'url', color: 'text', bool: 'checkbox', text: 'textarea', date: 'date' };
const groupHelp = {
    attention: 'The admin home marks work as late when it has waited longer than this.',
    announcement: 'One message at the top of every page, for visitors and members. It appears and disappears by itself on the dates you choose.',
    supporters: 'The page opens only when it is switched on and at least one partner journal is on the public list.',
    directories: 'A closed list shows "not found" and disappears from menus and sitemaps. Single pages, the site search and the member list of an organization still work.',
};
</script>

<template>
    <AdminLayout title="Settings & branding">
        <form class="space-y-6" @submit.prevent="form.put('/admin/settings', { preserveScroll: true })">
            <section v-for="(rows, group) in groups" :id="group" :key="group" class="form-card scroll-mt-24 space-y-4">
                <h2 class="text-xl font-semibold">{{ groupTitles[group] ?? group }}</h2>
                <p v-if="groupHelp[group]" class="text-sm text-ink-muted">{{ groupHelp[group] }}</p>
                <template v-for="s in rows" :key="s.key">
                <div :id="`setting-${s.key}`" class="flex scroll-mt-24 items-end gap-3">
                    <div class="flex-1"><Field v-model="form.values[s.key]" :type="s.options ? 'select' : (inputType[s.type] ?? 'text')" :options="s.options" :label="s.label" :help="s.missingKeys ? 'Not active: the keys are not in the server settings (.env) yet.' : null" :error="form.errors[`values.${s.key}`] || form.errors[s.key]" /></div>
                    <span v-if="s.type === 'color'" class="mb-1 h-9 w-9 rounded border border-line" :style="{ background: form.values[s.key] }" aria-hidden="true" />
                </div>
                <SignatureUpload v-if="s.key === 'membership.signature_style' && form.values[s.key] === 'image'" :image="signature" />
                </template>
            </section>
            <div v-if="form.hasErrors" role="alert" class="rounded-md border border-bad bg-paper p-4 text-sm">
                <p class="font-semibold text-bad">Nothing was saved yet. Please correct this and save again:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    <li v-for="p in problems" :key="p.key"><a :href="`#setting-${p.key}`" class="text-brand underline">{{ p.label }}</a>: {{ p.message }}</li>
                </ul>
            </div>
            <p v-else-if="form.recentlySuccessful" role="status" class="text-sm text-ok">Settings saved.</p>
            <button class="btn-primary" :disabled="form.processing">Save settings</button>
        </form>

        <section v-if="Object.keys(secrets).length" class="form-card mt-6">
            <h2 class="text-xl font-semibold">Status of keys and passwords</h2>
            <p class="mt-1 text-sm text-ink-muted">For information only, there is nothing to click here. For safety, keys are added on the server (.env) and never shown or changed on this page.</p>
            <dl class="mt-3 divide-y divide-line text-sm">
                <div v-for="(isSet, name) in secrets" :key="name" class="flex justify-between gap-4 py-2"><dt>{{ name }}</dt><dd :class="isSet ? 'text-ok' : 'text-ink-muted'">{{ isSet ? '✓ On the server' : 'Not added yet' }}</dd></div>
            </dl>
        </section>

        <BrandImages v-if="canBrand" :assets="assets" :uploaded="uploaded" />
    </AdminLayout>
</template>
