<script setup>
import { computed, reactive, ref } from 'vue';
import { Link, useForm, router, usePage } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Avatar from '../../../components/Avatar.vue';
import Field from '../../../components/Field.vue';
import VerificationList from '../../../components/VerificationList.vue';

const props = defineProps({ request: Object, member: Object, verifications: Array, claims: Array, reasonCodes: Array, reviewers: Array, can: Object, conflict: String });
const page = usePage();
const codes = (kind) => props.reasonCodes.filter((r) => r.applies_to === kind).map((r) => ({ value: r.code, label: r.label }));
const action = ref('approve');
const approve = useForm({ scope_note: '', expires_at: '', internal_note: '' });
const reject = useForm({ reason_code: null, public_reason: '', internal_note: '' });
const info = useForm({ reason_code: null, message: '', internal_note: '' });
const escalate = useForm({ note: '' });
const assignee = ref(null);
const revokeForms = reactive({});
const viewer = ref(null);
const errors = computed(() => page.props.errors ?? {});
const url = (a) => `/admin/verification/${props.request.ulid}/${a}`;
const revoke = (c) => router.post(`/admin/verification/claims/${c.ulid}/revoke`, revokeForms[c.ulid] ?? {}, { preserveScroll: true });
const scanNotes = { none: 'not scanned for viruses', waiting: 'waiting for the virus scan, can be opened after it', clean: 'no virus found', infected: 'virus found, file deleted' };
const methods = { staff_review: 'review by our staff', work_email: 'by work e-mail', rep_confirmation: 'by the organization', orcid: 'by signing in at ORCID' };
const actions = { approve: 'Approve', reject: 'Reject', 'request info': 'Ask for more', escalate: 'Pass on' };
</script>

<template>
    <AdminLayout :title="request.title">
        <p class="-mt-4 mb-6 text-sm"><Link href="/admin/verification" class="text-brand underline">Verification queue</Link></p>
        <p v-if="conflict" role="alert" class="card mb-4 text-sm text-warn">{{ conflict }}</p>
        <p v-if="errors.request" role="alert" class="mb-4 text-sm text-bad">{{ errors.request }}</p>
        <section class="card mb-6 p-0" aria-labelledby="all-verifications">
            <header class="flex flex-wrap items-center gap-3 border-b border-line px-3 py-3 text-sm">
                <Avatar :name="member.name" :src="member.photo" />
                <div class="min-w-0 break-words">
                    <h2 id="all-verifications" class="font-sans text-base font-semibold">{{ member.name }}: {{ verifications.length === 1 ? 'one request' : `all ${verifications.length} requests` }}</h2>
                    <p class="text-ink-muted">Account {{ member.account_age_days }} days old · {{ member.status }} · <span class="font-mono">{{ member.membership ?? 'no number' }}</span></p>
                </div>
                <Link :href="`/admin/members/${member.ulid}`" class="btn-secondary ml-auto">Member's page</Link>
            </header>
            <VerificationList :requests="verifications" :current="request.ulid" />
        </section>
        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            <div class="space-y-6">
                <section class="card text-sm">
                    <h2 class="text-lg font-semibold">This request</h2>
                    <dl class="mt-2 grid grid-cols-[8rem_1fr] gap-y-1">
                        <dt class="text-ink-subtle">About</dt><dd>{{ request.kind }}</dd>
                        <dt class="text-ink-subtle">Status</dt><dd>{{ request.status }}</dd>
                        <dt class="text-ink-subtle">Submitted</dt><dd>{{ request.submitted_at }} (due {{ request.sla_due_at }})</dd>
                        <dt class="text-ink-subtle">Reviewer</dt><dd>{{ request.reviewer ?? 'Unassigned' }}</dd>
                    </dl>
                    <p v-if="request.statement" class="mt-3 whitespace-pre-line"><strong>Member statement:</strong> {{ request.statement }}</p>
                    <div v-if="request.organization" class="mt-3 rounded-md bg-paper-alt p-3">
                        <p class="font-semibold">{{ request.organization.official_name }}</p>
                        <p>{{ request.organization.city }} {{ request.organization.country_code }}</p>
                        <a v-if="request.organization.website_url" :href="request.organization.website_url" target="_blank" rel="noopener noreferrer" class="text-brand underline">{{ request.organization.website_url }}</a>
                        <p v-for="n in request.numbers" :key="n.value">{{ n.label }}: <a :href="n.url" target="_blank" rel="noopener noreferrer" class="text-brand underline">{{ n.value }}</a></p>
                        <p v-if="request.numbers.length" class="mt-1 text-xs text-ink-muted">Entered by the member. After you approve the organization, check these under Organizations → Review identifiers.</p>
                    </div>
                </section>
                <section v-for="c in claims" :key="c.ulid" class="card text-sm">
                    <h2 class="text-lg font-semibold">{{ c.type }} <span class="font-sans text-xs font-normal text-ink-subtle">{{ methods[c.method] ?? c.method }}</span></h2>
                    <p class="mt-1">As entered by the member: <strong>{{ c.summary }}</strong></p>
                    <p v-if="c.dispute" class="mt-3 rounded-md bg-paper-alt p-3"><strong class="text-warn">Disputed.</strong> The organization declined on {{ c.dispute.at }}{{ c.dispute.by ? ` (${c.dispute.by})` : '' }}.<strong v-if="c.dispute.name_hidden"> The member does not see this name; do not mention it to them.</strong> The member disagrees; what they sent is below. Both sides are told your decision.</p>
                    <div v-if="c.authorship" class="mt-3 space-y-1 break-words rounded-md bg-paper-alt p-3">
                        <p class="font-semibold"><a v-if="c.authorship.url" :href="c.authorship.url" target="_blank" rel="noopener noreferrer" class="text-brand underline">{{ c.authorship.title }}</a><template v-else>{{ c.authorship.title }}</template></p>
                        <p v-if="c.authorship.typed" class="text-warn">It has no DOI. The member typed these details, so check that the publication exists, too.</p>
                        <p>Listed as: {{ c.authorship.listed_as }}</p>
                        <p v-if="!c.authorship.typed">ORCID iD from the publisher: {{ c.authorship.publisher_orcid ?? 'none' }}</p>
                        <p>{{ c.authorship.member_orcid_proven ? 'ORCID iD the member proved by signing in' : 'ORCID iD the member typed' }}: {{ c.authorship.member_orcid ?? 'none' }}</p>
                        <p v-for="o in c.authorship.others" :key="o.ulid" class="text-bad">Also claimed by <a :href="`/admin/members/${o.ulid}`" class="underline">{{ o.name }}</a>{{ o.confirmed ? ', who is already confirmed. Revoke that verification first, if it is wrong.' : '. Approving this request hides their entry.' }}</p>
                        <p class="text-xs text-ink-muted">A matching name or a typed ORCID iD is not proof. Look for a source the member controls, such as their page at the organization.</p>
                    </div>
                    <p class="mt-1">Status: {{ c.status_label }}<span v-if="c.expires_at"> · expires {{ c.expires_at }}</span></p>
                    <p v-if="c.scope_note" class="mt-1 text-ink-muted">Scope: {{ c.scope_note }}</p>
                    <h3 class="mt-3 font-semibold">Evidence</h3>
                    <ul class="mt-1 space-y-1">
                        <li v-for="e in c.evidence" :key="e.ulid">
                            {{ e.type }}<span v-if="e.name"> · {{ e.name }}</span><span v-if="e.size_kb"> · {{ e.size_kb }} kB</span>
                            <span v-if="scanNotes[e.scan]" :class="e.scan === 'clean' ? 'text-ink-muted' : 'text-warn'"> · {{ scanNotes[e.scan] }}</span>
                            <span v-if="e.note" class="block text-ink-muted">{{ e.note }}</span>
                            <span v-if="e.purged" class="text-ink-subtle"> · deleted (hash {{ e.sha256?.slice(0, 12) }}…)</span>
                            <button v-else-if="e.viewable" type="button" class="ml-2 text-brand underline" @click="viewer = { url: `/admin/verification/evidence/${e.ulid}`, mime: e.mime }">View (logged)</button>
                        </li>
                        <li v-if="!c.evidence.length" class="text-ink-subtle">None.</li>
                    </ul>
                    <h3 class="mt-3 font-semibold">Decisions</h3>
                    <ul class="mt-1 space-y-1"><li v-for="(r, i) in c.reviews" :key="i">{{ r.at }} · {{ r.decision }} <span v-if="r.reason_code">({{ r.reason_code }})</span><span v-if="r.public" class="block text-ink-muted">To member: {{ r.public }}</span><span v-if="r.internal" class="block text-warn">Internal: {{ r.internal }}</span></li></ul>
                    <details class="mt-3"><summary class="cursor-pointer">Timeline ({{ c.events.length }})</summary>
                        <ul class="mt-1 text-xs"><li v-for="(e, i) in c.events" :key="i">{{ e.at }} · {{ e.event }}<span v-if="e.actor"> · user #{{ e.actor }}</span></li></ul></details>
                    <div v-if="c.status === 'approved' && can.revoke" class="mt-3 space-y-2 border-t border-line pt-3">
                        <Field :model-value="revokeForms[c.ulid]?.reason_code ?? null" type="select" label="Revoke: reason" :options="codes('revoke')" @update:model-value="(v) => (revokeForms[c.ulid] = { ...(revokeForms[c.ulid] ?? {}), reason_code: v })" />
                        <button type="button" class="btn-secondary text-bad" @click="revoke(c)">Revoke this verification</button>
                    </div>
                </section>
            </div>

            <div class="space-y-6">
                <section v-if="viewer" class="card">
                    <div class="mb-2 flex items-center justify-between"><p class="text-sm font-semibold text-bad">Confidential – viewing is logged</p><button type="button" class="text-sm underline" @click="viewer = null">Close</button></div>
                    <div class="relative">
                        <iframe :src="viewer.url" title="Evidence document" class="h-[70vh] w-full rounded border border-line" referrerpolicy="no-referrer"></iframe>
                        <div aria-hidden="true" class="pointer-events-none absolute inset-0 flex items-center justify-center text-3xl font-bold text-bad opacity-15 -rotate-12">CONFIDENTIAL · {{ page.props.auth.name }}</div>
                    </div>
                </section>

                <section v-if="request.open && can.decide" class="card space-y-4">
                    <div><h2 class="text-lg font-semibold">Decide this request</h2><p v-if="verifications.filter((v) => v.open).length > 1" class="text-sm text-ink-muted">Your decision is only for this request. The member's other open requests stay open.</p></div>
                    <div class="flex flex-wrap gap-2">
                        <select v-model="assignee" aria-label="Assign to" class="rounded-md border border-line px-2 py-1 text-sm"><option :value="null">Unassigned</option><option v-for="r in reviewers" :key="r.id" :value="r.id">{{ r.name }}</option></select>
                        <button type="button" class="btn-secondary" @click="router.post(url('assign'), { assignee }, { preserveScroll: true })">Assign</button>
                        <p v-if="errors.assignee" class="text-sm text-bad">{{ errors.assignee }}</p>
                    </div>
                    <div role="tablist" class="flex gap-1 border-b border-line">
                        <button v-for="(label, a) in actions" :key="a" type="button" role="tab" :aria-selected="action === a" class="px-3 py-2 text-sm" :class="action === a ? 'border-b-2 border-brand font-semibold' : 'text-ink-muted'" @click="action = a">{{ label }}</button>
                    </div>
                    <form v-if="action === 'approve'" class="space-y-3" @submit.prevent="approve.post(url('approve'))">
                        <Field v-model="approve.scope_note" type="textarea" label="Scope: exactly what was confirmed (shown to the member and on the badge record)" required :error="approve.errors.scope_note" />
                        <Field v-model="approve.expires_at" type="date" label="Expires (optional)" :error="approve.errors.expires_at" />
                        <Field v-model="approve.internal_note" type="textarea" label="Internal note (staff only)" />
                        <button class="btn-primary" :disabled="approve.processing">Approve</button>
                    </form>
                    <form v-if="action === 'reject'" class="space-y-3" @submit.prevent="reject.post(url('reject'))">
                        <Field v-model="reject.reason_code" type="select" label="Reason" :options="codes('reject')" required :error="reject.errors.reason_code" />
                        <Field v-model="reject.public_reason" type="textarea" label="Message to the member (optional; defaults to the reason's text)" />
                        <Field v-model="reject.internal_note" type="textarea" label="Internal note (staff only)" />
                        <button class="btn-primary" :disabled="reject.processing">Reject</button>
                    </form>
                    <form v-if="action === 'request info'" class="space-y-3" @submit.prevent="info.post(url('request-info'), { preserveScroll: true })">
                        <Field v-model="info.reason_code" type="select" label="Template" :options="codes('request_info')" />
                        <Field v-model="info.message" type="textarea" label="Message to the member" :error="info.errors.message" />
                        <Field v-model="info.internal_note" type="textarea" label="Internal note (staff only)" />
                        <button class="btn-primary" :disabled="info.processing">Send</button>
                    </form>
                    <form v-if="action === 'escalate'" class="space-y-3" @submit.prevent="escalate.post(url('escalate'))">
                        <Field v-model="escalate.note" type="textarea" label="Why (staff only)" required :error="escalate.errors.note" />
                        <button class="btn-primary" :disabled="escalate.processing">Escalate</button>
                    </form>
                </section>
                <p v-else-if="!request.open" class="card text-sm text-ink-muted">This request is closed.</p>
            </div>
        </div>
    </AdminLayout>
</template>
