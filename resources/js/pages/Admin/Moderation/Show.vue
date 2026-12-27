<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ record: Object, member: Object, reports: Array, earlier: Array, reasons: Array, conflict: String, can: Object });
const url = `/admin/moderation/${props.record.id}`;
const decision = useForm({ outcome: null, reason: null, member_note: '', internal_note: '' });
const appeal = useForm({ accept: null, note: '' });
const lift = useForm({ note: '' });
const outcomes = computed(() => [
    { value: 'none', label: 'No action', help: 'Nothing breaks the community guidelines. The member is not told about the report.' },
    { value: 'warn', label: 'Warn the member', help: 'The profile stays visible.' },
    { value: 'hide', label: 'Hide the profile', help: 'Only the member can see it, and can still correct it.' },
    ...(props.can.suspend ? [{ value: 'suspend', label: 'Suspend the account', help: 'The member can only read, download their data and appeal.' }] : []),
]);
const decideAppeal = (accept) => appeal.transform((d) => ({ ...d, accept })).post(`${url}/appeal`, { preserveScroll: true });
</script>

<template>
    <AdminLayout :title="member.name">
        <p class="mb-4 text-sm"><Link href="/admin/moderation" class="text-brand underline">← Reported members</Link></p>
        <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <div class="min-w-0 space-y-6">
                <section v-if="record.appeal" class="card break-words" aria-labelledby="appeal">
                    <p class="eyebrow">{{ record.appeal.on }}</p>
                    <h2 id="appeal" class="mt-1 text-xl font-semibold">Appeal: {{ record.appeal.status }}</h2>
                    <p class="mt-3 max-w-reading whitespace-pre-line text-sm">{{ record.appeal.statement }}</p>
                    <p v-if="record.appeal.note" class="mt-3 max-w-reading whitespace-pre-line text-sm text-ink-muted"><strong>Our answer:</strong> {{ record.appeal.note }}</p>
                    <form v-if="can.appeal && !conflict" class="mt-4 max-w-reading space-y-3" @submit.prevent>
                        <Field v-model="appeal.note" type="textarea" label="Reason (sent to the member)" required :maxlength="1000" :error="appeal.errors.note || appeal.errors.case" />
                        <div class="flex flex-wrap gap-3">
                            <button type="button" class="btn-primary" :disabled="appeal.processing" @click="decideAppeal(true)">Accept and take the decision back</button>
                            <button type="button" class="btn-secondary" :disabled="appeal.processing" @click="decideAppeal(false)">Keep the decision</button>
                        </div>
                    </form>
                </section>

                <section v-if="!record.open" class="card break-words text-sm" aria-labelledby="decision">
                    <p class="eyebrow">{{ record.decided }}</p>
                    <h2 id="decision" class="mt-1 text-xl font-semibold">{{ record.outcome }}</h2>
                    <p v-if="record.lifted" class="mt-1 font-semibold text-ok">Taken back on {{ record.lifted }}</p>
                    <p v-if="record.reason" class="mt-3"><strong>Reason:</strong> {{ record.reason }}</p>
                    <p v-if="record.member_note" class="mt-1 max-w-reading whitespace-pre-line"><strong>Sent to the member:</strong> {{ record.member_note }}</p>
                    <p v-if="record.internal_note" class="mt-1 max-w-reading whitespace-pre-line text-ink-muted"><strong>Staff only:</strong> {{ record.internal_note }}</p>
                    <form v-if="can.lift && !conflict" class="mt-5 max-w-reading space-y-3 border-t border-line pt-4" @submit.prevent="lift.post(`${url}/lift`, { preserveScroll: true })">
                        <Field v-model="lift.note" type="textarea" label="Why do you take it back? (sent to the member)" required :maxlength="1000" :error="lift.errors.note || lift.errors.case" />
                        <button class="btn-secondary" :disabled="lift.processing">Take the decision back</button>
                    </form>
                </section>

                <section aria-labelledby="reports">
                    <h2 id="reports" class="mb-3 text-xl font-semibold">Reports</h2>
                    <ul v-if="reports.length" class="space-y-4">
                        <li v-for="r in reports" :key="r.id" class="card break-words text-sm">
                            <p class="font-semibold">{{ r.reason }}</p>
                            <p class="mt-2 max-w-reading whitespace-pre-line">{{ r.details }}</p>
                            <p class="mt-1 text-xs text-ink-subtle">Sent by {{ r.from }} on {{ r.on }}</p>
                            <details v-if="r.saw.post" class="mt-3" open><summary class="cursor-pointer text-brand underline">Reported {{ r.saw.post.kind }}</summary>
                                <p class="mt-2 font-semibold"><template v-if="r.saw.post.kind === 'reply'">To: </template>{{ r.saw.post.title }}</p>
                                <p class="mt-1 max-w-reading whitespace-pre-line text-ink-muted">{{ r.saw.post.text }}</p>
                                <p v-if="r.saw.post.kind !== 'reply'" class="mt-2 text-sm">To take it offline, open <a href="/admin/collaborations?show=open" class="text-brand underline">Collaboration requests</a>.</p>
                            </details>
                            <details class="mt-3"><summary class="cursor-pointer text-brand underline">Profile at that time</summary>
                                <p class="mt-2 font-semibold">{{ r.saw.name }}</p><p v-if="r.saw.headline">{{ r.saw.headline }}</p>
                                <p class="mt-1 max-w-reading whitespace-pre-line text-ink-muted">{{ r.saw.about ?? 'No "About" text was visible.' }}</p>
                            </details>
                        </li>
                    </ul>
                    <p v-else class="card text-sm text-ink-muted">Staff opened this case without a report.</p>
                </section>

                <p v-if="conflict" class="card text-sm text-warn">{{ conflict }}</p>
                <form v-else-if="can.decide" class="card space-y-4" @submit.prevent="decision.post(`${url}/decide`, { preserveScroll: true })">
                    <h2 class="text-xl font-semibold">Decide</h2>
                    <fieldset class="space-y-2 text-sm">
                        <legend class="sr-only">What to do</legend>
                        <label v-for="o in outcomes" :key="o.value" class="flex items-start gap-3 rounded-md border border-line p-3">
                            <input v-model="decision.outcome" type="radio" name="outcome" :value="o.value" class="mt-1" />
                            <span><strong class="block">{{ o.label }}</strong><span class="text-ink-muted">{{ o.help }}</span></span>
                        </label>
                        <p v-if="decision.errors.outcome || decision.errors.case || decision.errors.status" class="text-bad" role="alert">{{ decision.errors.outcome || decision.errors.case || decision.errors.status }}</p>
                    </fieldset>
                    <div class="max-w-reading space-y-4">
                        <template v-if="decision.outcome && decision.outcome !== 'none'">
                            <Field v-model="decision.reason" type="select" label="Reason" :options="reasons" placeholder="Choose a reason" required :error="decision.errors.reason" />
                            <Field v-model="decision.member_note" type="textarea" label="Explanation (sent to the member)" required :maxlength="1000" :error="decision.errors.member_note" help="Say what is wrong and how to correct it. Do not mention who reported it." />
                        </template>
                        <Field v-model="decision.internal_note" type="textarea" label="Note for staff (optional)" :maxlength="2000" :error="decision.errors.internal_note" />
                        <button class="btn-primary" :disabled="decision.processing || !decision.outcome">Close the case</button>
                    </div>
                </form>
            </div>

            <aside class="min-w-0 space-y-6 text-sm">
                <section class="card break-words" aria-labelledby="now">
                    <h2 id="now" class="eyebrow">Profile now</h2>
                    <p class="mt-2 font-semibold">{{ member.name }}</p>
                    <p v-if="member.headline">{{ member.headline }}</p>
                    <p v-if="member.about" class="mt-2 whitespace-pre-line text-ink-muted">{{ member.about }}</p>
                    <p class="mt-3 text-ink-subtle">{{ member.status }} · joined {{ member.joined }}</p>
                    <p class="mt-3 flex flex-wrap gap-4"><a v-if="member.url" :href="member.url" target="_blank" rel="noopener" class="text-brand underline">Open the profile</a><Link :href="`/admin/members/${member.ulid}`" class="text-brand underline">Open the account</Link></p>
                </section>
                <section class="card" aria-labelledby="earlier">
                    <h2 id="earlier" class="eyebrow">Earlier cases</h2>
                    <ul v-if="earlier.length" class="mt-2 space-y-1"><li v-for="e in earlier" :key="e.id"><Link :href="`/admin/moderation/${e.id}`" class="text-brand underline">{{ e.outcome }}</Link> <span class="text-ink-subtle">{{ e.on }}</span></li></ul>
                    <p v-else class="mt-2 text-ink-muted">None.</p>
                </section>
            </aside>
        </div>
    </AdminLayout>
</template>
