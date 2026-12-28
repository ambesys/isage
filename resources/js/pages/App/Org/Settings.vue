<script setup>
import { ask } from '../../../ask.js';
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import ReplaceCertificate from '../../../components/ReplaceCertificate.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import { useUnsaved } from '../../../unsaved';

const props = defineProps({ workspace: Object, memberId: Number, onlyOwner: Boolean, parts: Object });
const base = `/app/org/${props.workspace.ulid}`;
const m = computed(() => props.parts.membership?.membership);
const manage = computed(() => props.parts.membership?.manage && m.value);
const name = useForm({ public_name_on_verify: true, certificate_name_latin: m.value?.certificate_name_latin ?? '' });
useUnsaved(() => name.isDirty && !name.processing);
const leaving = useForm({});
const leave = async () => (await ask(`Leave ${props.workspace.name}?\nYou can come back only if another representative invites you.`, 'Leave', { danger: true })) && leaving.delete(`${base}/representatives/${props.memberId}`, { preserveScroll: true });
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="Settings">
        <div class="grid grid-cols-1 gap-6">
            <section v-if="manage" class="card" aria-labelledby="latin-h">
                <h2 id="latin-h" class="text-xl font-semibold">Name on the certificate</h2>
                <form class="mt-4 max-w-form space-y-4" @submit.prevent="name.put(`/app/membership/${m.ulid}`, { preserveScroll: true })">
                    <Field v-model="name.certificate_name_latin" label="Name in Latin letters (optional)" :maxlength="200" :error="name.errors.certificate_name_latin"
                        help="Only needed if the name uses a script such as Arabic, Devanagari, Chinese or Japanese. The certificate shows it the next time it is opened." />
                    <button class="btn-primary" :disabled="name.processing">Save</button>
                </form>
            </section>
            <section v-if="manage && m.status === 'active' && m.certificate" class="card" aria-labelledby="replace-h">
                <h2 id="replace-h" class="text-xl font-semibold">Replace the certificate</h2>
                <ReplaceCertificate class="mt-2" :membership="m" />
            </section>
            <section class="card" aria-labelledby="leave-h">
                <h2 id="leave-h" class="text-xl font-semibold">Leave this organization</h2>
                <p v-if="onlyOwner" class="mt-2 text-sm text-ink-muted">You are the only owner, so you cannot leave yet. <Link :href="`${base}/representatives`" class="text-brand underline">Invite another owner</Link> first.</p>
                <template v-else>
                    <p class="mt-2 text-sm text-ink-muted">You will no longer see this workspace. The affiliation on your own profile stays.</p>
                    <button type="button" class="btn-secondary mt-3 text-bad" :disabled="leaving.processing" @click="leave">Leave</button>
                </template>
                <p v-if="leaving.errors.member" role="alert" class="mt-2 text-sm text-bad">{{ leaving.errors.member }}</p>
            </section>
        </div>
        <template #aside>
            <InfoCard title="ID and verification code">
                <p>The organization's ID is permanent. The verification code belongs to one certificate, and changes only if you replace it.</p>
            </InfoCard>
        </template>
    </OrgWorkspace>
</template>
