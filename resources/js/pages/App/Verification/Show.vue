<script setup>
import { ask } from '../../../ask.js';
import { computed, reactive } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ request: Object, claims: Array });
const disputing = computed(() => props.claims.some((c) => c.can_dispute));
const respond = useForm({ note: '', files: [] });
const orgEmail = useForm({ email: '' });
const codes = reactive({});
const codeErrors = reactive({});
const sendCode = (c) => router.post(`/app/verification/claims/${c.ulid}/code`, { code: codes[c.ulid] ?? '' }, { preserveScroll: true, onError: (e) => (codeErrors[c.ulid] = e.code) });
const withdraw = async (purge) => {
    if (await ask(purge ? 'Withdraw and delete your documents now?' : 'Withdraw this request?', 'Withdraw', { danger: true })) router.post(`/app/verification/${props.request.ulid}/withdraw`, { purge_now: purge }, { preserveScroll: true });
};
const tone = (s) => ({ approved: 'text-ok', rejected: 'text-bad', revoked: 'text-bad' })[s] ?? 'text-ink';
</script>

<template>
    <ProfileEditor tab="Verification" title="Verification request">
        <div class="grid grid-cols-1 gap-6">
            <section v-for="c in claims" :key="c.ulid" class="card space-y-3">
                <p class="eyebrow">{{ c.type_label }}</p>
                <h2 class="text-xl font-semibold">{{ c.summary }}</h2>
                <p class="font-semibold" :class="tone(c.status)">{{ c.status_label }}<span v-if="c.expires_at" class="font-normal text-ink-muted"> · valid until {{ c.expires_at }}</span></p>
                <p v-if="c.organization_decision" class="text-sm">{{ c.organization_decision.confirmed ? 'Confirmed' : 'Declined' }} for the organization by {{ c.organization_decision.by }} on {{ c.organization_decision.at }}. Your profile shows only the organization.</p>
                <p v-if="c.scope_note" class="text-sm">What was confirmed: {{ c.scope_note }}</p>
                <div v-for="(r, i) in c.reasons" :key="i" class="rounded-md bg-paper-alt p-3 text-sm"><span class="text-ink-subtle">{{ r.at }} · {{ r.decision.replace('_', ' ') }}:</span> {{ r.text }}</div>

                <form v-if="c.awaiting_code" class="flex flex-wrap items-end gap-2" @submit.prevent="sendCode(c)">
                    <div><label :for="`code-${c.ulid}`" class="block text-sm font-medium">6-digit code from the e-mail</label>
                        <input :id="`code-${c.ulid}`" v-model="codes[c.ulid]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" class="rounded-md border border-line px-3 py-2 font-mono" /></div>
                    <button class="btn-primary">Confirm</button>
                    <p v-if="codeErrors[c.ulid]" class="w-full text-sm text-bad">{{ codeErrors[c.ulid] }}</p>
                </form>

                <form v-if="request.open && c.type === 'org_representative_authority'" class="space-y-2 border-t border-line pt-3" @submit.prevent="orgEmail.post(`/app/verification/${request.ulid}/work-email`, { preserveScroll: true })">
                    <Field v-model="orgEmail.email" type="email" label="Confirm a work e-mail on the organization's website domain (optional, speeds up review)" :error="orgEmail.errors.email" />
                    <button class="btn-secondary" :disabled="orgEmail.processing">Send code</button>
                </form>

                <div v-if="c.evidence.length" class="text-sm"><h3 class="font-semibold">Evidence</h3>
                    <ul class="mt-1 space-y-1 break-words"><li v-for="(e, i) in c.evidence" :key="i">{{ e.type.replace('_', ' ') }}<span v-if="e.name"> · {{ e.name }}</span><span v-if="e.note"> · {{ e.note }}</span> · added {{ e.added }}<span v-if="e.deleted" class="text-ink-subtle"> · file deleted</span></li></ul></div>
                <details class="text-sm"><summary class="cursor-pointer">History</summary><ul class="mt-1"><li v-for="(t, i) in c.timeline" :key="i" class="text-ink-muted">{{ t.at }} · {{ t.event }}</li></ul></details>
            </section>

            <section v-if="request.open" class="card space-y-3">
                <h2 class="text-lg font-semibold">{{ disputing ? 'Dispute this decision' : request.status === 'more_info_requested' ? 'Send the requested information' : 'Add documents' }}</h2>
                <p v-if="disputing" class="text-sm text-ink-muted">Say why the affiliation is right, or add a document that shows it, such as an appointment letter. Our staff check it and decide. The organization is told that you dispute the decision, and the result. It never sees your note or documents.</p>
                <form class="space-y-3" @submit.prevent="respond.post(`/app/verification/${request.ulid}/evidence`, { forceFormData: true, preserveScroll: true, onSuccess: () => respond.reset() })">
                    <input type="file" multiple accept=".pdf,.jpg,.jpeg,.png" aria-label="Documents" class="file-field" @change="(e) => (respond.files = Array.from(e.target.files ?? []))" />
                    <p v-if="respond.errors.files || respond.errors['files.0']" class="text-sm text-bad">{{ respond.errors.files || respond.errors['files.0'] }}</p>
                    <Field v-model="respond.note" type="textarea" :label="disputing ? 'Your reasons' : 'Note (optional)'" :maxlength="2000" />
                    <button class="btn-primary" :disabled="respond.processing">{{ disputing ? 'Send to staff' : 'Send' }}</button>
                </form>
                <div class="flex flex-wrap gap-2 border-t border-line pt-3">
                    <button type="button" class="btn-secondary" @click="withdraw(false)">Withdraw</button>
                    <button type="button" class="btn-secondary text-bad" @click="withdraw(true)">Withdraw and delete my documents now</button>
                </div>
            </section>
            <p v-else class="text-sm text-ink-muted">Documents are deleted {{ request.retention_days }} days after the final decision. The decision record remains.</p>
        </div>
        <template #aside>
            <InfoCard title="How a check works">
                <ol class="list-decimal space-y-1.5 pl-5"><li>You choose one item on your profile.</li><li>You confirm a work e-mail, ask the organization or upload documents.</li><li>The item gets a badge that says what was checked, how and when.</li></ol>
                <p><a href="/verification-policy" class="text-brand underline">How we verify</a></p>
            </InfoCard>
            <InfoCard title="Your documents"><p>Encrypted, seen only by verification staff and deleted after the decision.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
