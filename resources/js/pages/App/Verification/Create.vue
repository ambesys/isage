<script setup>
import { computed, ref } from 'vue';
import { useForm, Link } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ targets: Object, types: Array, chosen: Object });
const docs = useForm({ claim_type: props.types.some((t) => t.value === props.chosen?.type) ? props.chosen.type : 'affiliation', target: null, statement: '', files: [] });
const email = useForm({ target: null, email: '' });
const confirm = useForm({ target: null });
const items = computed(() => props.targets[docs.claim_type] ?? []);
if (items.value.some((i) => i.ulid === props.chosen?.target)) docs.target = props.chosen.target;
const authorship = computed(() => docs.claim_type === 'authorship');
const selected = computed(() => items.value.find((i) => i.ulid === docs.target));
const method = ref('documents');
const pickFiles = (e) => (docs.files = Array.from(e.target.files ?? []));
const submit = () => {
    if (method.value === 'work_email') email.transform((d) => ({ ...d, target: docs.target })).post('/app/verification/work-email');
    else if (method.value === 'organization') confirm.transform(() => ({ target: docs.target })).post('/app/verification/organization-confirmation');
    else docs.post('/app/verification', { forceFormData: true });
};
const emailHelp = computed(() => {
    const org = selected.value?.organization;
    if (!org) return 'Choose the institution from the list on your profile first.';
    return org.domains.length
        ? `Fastest. Use an address at ${org.domains.join(', ')}.`
        : 'If your address matches the institution’s website, our staff check the domain once. Then you get your code.';
});
const errors = computed(() => ({ ...docs.errors, ...email.errors, ...confirm.errors }));
</script>

<template>
    <ProfileEditor tab="Verification" title="Verify an item">
        <form class="form-card space-y-5" @submit.prevent="submit">
            <Field v-model="docs.claim_type" type="select" label="What would you like verified?" :options="types" @update:model-value="docs.target = null; method = 'documents'" />
            <Field v-model="docs.target" type="select" label="Which item on your profile?" :options="items.map((i) => ({ value: i.ulid, label: i.label }))" placeholder="Choose an item" :error="errors.target" />
            <p v-if="!items.length" class="text-sm text-ink-muted">You have no items of this kind yet. <Link :href="authorship ? '/app/profile/publications' : '/app/profile/affiliations'" class="text-brand underline">Add them to your profile</Link> first.</p>

            <fieldset v-if="docs.claim_type === 'affiliation' && selected" class="space-y-2">
                <legend class="text-sm font-medium">How should we confirm it?</legend>
                <label class="flex items-start gap-2 text-sm"><input v-model="method" type="radio" value="work_email" :disabled="!selected.organization" />
                    <span>With a code sent to my work e-mail <span class="block text-xs text-ink-subtle">{{ emailHelp }}</span></span></label>
                <label class="flex items-start gap-2 text-sm"><input v-model="method" type="radio" value="organization" :disabled="!selected.organization?.has_representatives" />
                    <span>Ask {{ selected.organization?.name ?? 'the organization' }} to confirm <span class="block text-xs text-ink-subtle">{{ selected.organization?.has_representatives ? 'Its representatives see only what you listed, never your documents.' : 'The organization has no representatives on the platform yet.' }}</span></span></label>
                <label class="flex items-start gap-2 text-sm"><input v-model="method" type="radio" value="documents" /> <span>Upload documents for staff review</span></label>
            </fieldset>

            <Field v-if="method === 'work_email'" v-model="email.email" type="email" label="Work e-mail address" required :error="errors.email" help="We only keep the domain, not the full address." />

            <template v-if="method === 'documents'">
                <Field v-if="authorship" v-model="docs.statement" type="textarea" label="How can we check that this is you?" :maxlength="2000" :error="errors.statement"
                    help="For example, a link to your page at the institution that lists this publication. A matching name is not enough." />
                <div class="space-y-1">
                    <label for="files" class="block text-sm font-medium">Supporting documents <span v-if="authorship" class="font-normal text-ink-subtle">(optional)</span><span v-else class="text-bad" aria-hidden="true">*</span></label>
                    <input id="files" type="file" multiple accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="block max-w-full text-sm" @change="pickFiles" />
                    <p class="text-xs text-ink-subtle">PDF, JPEG or PNG, up to 5 files of 10 MB each. Files are encrypted, seen only by verification staff, and deleted after the decision. Remove information we do not need, such as ID numbers.</p>
                    <p v-if="errors.files || errors['files.0']" class="text-sm text-bad">{{ errors.files || errors['files.0'] }}</p>
                </div>
                <Field v-if="!authorship" v-model="docs.statement" type="textarea" label="Anything we should know (optional)" :maxlength="2000" />
            </template>

            <button class="btn-primary" :disabled="!docs.target || docs.processing || email.processing || confirm.processing">Continue</button>
        </form>
        <template #aside>
            <InfoCard title="How a check works">
                <ol class="list-decimal space-y-1.5 pl-5"><li>You choose one item on your profile.</li><li>You confirm a work e-mail, ask the institution or upload documents.</li><li>The item gets a badge that says what was checked, how and when.</li></ol>
                <p><a href="/verification-policy" class="text-brand underline">How we verify</a></p>
                <p><a href="/independent-scholars" class="text-brand underline">No institution? Your ways to verify</a></p>
            </InfoCard>
            <InfoCard title="Your documents"><p>Encrypted, seen only by verification staff and deleted after the decision.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
