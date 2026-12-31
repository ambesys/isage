<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { ask } from '../../../ask.js';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';
import { useUnsaved } from '../../../unsaved';

const props = defineProps({ workspace: Object, offers: Array, least: Number, supporting: Boolean, dates: Object });
const base = `/app/org/${props.workspace.ulid}/partner`;
const labels = { submitted: 'Waiting for our check', approved: 'On the public list', declined: 'Not accepted', withdrawn: 'Withdrawn', ended: 'Ended', expired: 'Last day has passed' };
const current = computed(() => props.offers.filter((o) => ['submitted', 'approved'].includes(o.status)));
const earlier = computed(() => props.offers.filter((o) => !['submitted', 'approved'].includes(o.status)));
const last = props.offers[0];
const form = useForm({ discount_percent: last?.discount_percent ?? props.least, applies_to: last?.applies_to ?? '', conditions: last?.conditions ?? '', ends_on: last && last.ends_on >= props.dates.min ? last.ends_on : '', terms: false });
useUnsaved(() => form.isDirty && !form.processing);
const send = () => form.post(base, { preserveScroll: true, onSuccess: () => { form.terms = false; form.defaults(); } });
const stopping = useForm({});
const stop = async (o) => (await ask(o.status === 'approved' ? 'End this offer?\nIt leaves the public list at once.' : 'Withdraw this offer?\nOur staff will no longer check it.', o.status === 'approved' ? 'End offer' : 'Withdraw', { danger: true })) && stopping.delete(`${base}/${o.ulid}`, { preserveScroll: true });
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="Partner offer">
        <div class="grid grid-cols-1 gap-6">
            <section v-for="o in current" :key="o.ulid" class="card break-words">
                <p class="eyebrow">{{ labels[o.status] }}</p>
                <h2 class="mt-1 text-xl font-semibold">{{ o.discount_percent }}% off, until {{ o.until }}</h2>
                <p class="mt-2 max-w-reading">{{ o.applies_to }}</p>
                <p v-if="o.conditions" class="mt-1 max-w-reading whitespace-pre-line text-sm text-ink-muted">{{ o.conditions }}</p>
                <button type="button" class="btn-secondary mt-3 text-bad" :disabled="stopping.processing" @click="stop(o)">{{ o.status === 'approved' ? 'End offer' : 'Withdraw' }}</button>
            </section>
            <p v-if="stopping.errors.offer" role="alert" class="text-sm text-bad">{{ stopping.errors.offer }}</p>
            <section class="card" aria-labelledby="offer-h">
                <h2 id="offer-h" class="text-xl font-semibold">{{ current.length ? 'Change the offer' : 'Become a partner' }}</h2>
                <p class="mt-1 max-w-reading text-sm text-ink-muted">Offer a discount on your publication fees. Joining is free.<template v-if="current.length"> A new version replaces the current one after our check.</template></p>
                <form class="mt-4 max-w-form space-y-4" @submit.prevent="send">
                    <Field v-model="form.discount_percent" type="number" label="Discount in percent" required :error="form.errors.discount_percent" :help="`At least ${least}%, the same minimum for every partner.`" />
                    <Field v-model="form.applies_to" type="textarea" label="Which journals and fees?" required :maxlength="500" :error="form.errors.applies_to" help='For example: "The article fee of all our journals".' />
                    <Field v-model="form.conditions" type="textarea" label="Conditions (optional)" :maxlength="1000" :error="form.errors.conditions" help="Anything an author must know, for example that it cannot be combined with another discount." />
                    <Field v-model="form.ends_on" type="date" label="Last day" required :error="form.errors.ends_on" help="Between one month and three years from today. You can renew it." />
                    <Field v-model="form.terms" type="checkbox" label="We will honour this offer until its last day, and it will not affect peer review or acceptance." required :error="form.errors.terms" />
                    <button class="btn-primary" :disabled="form.processing">Send for a check</button>
                </form>
            </section>
            <section v-if="earlier.length" class="card" aria-labelledby="earlier-h">
                <h2 id="earlier-h" class="text-xl font-semibold">Earlier offers</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    <li v-for="o in earlier" :key="o.ulid" class="break-words py-3"><strong>{{ o.discount_percent }}%, until {{ o.until }}</strong> · {{ labels[o.status] }}<p v-if="o.reason" class="mt-1 text-ink-muted">{{ o.reason }}</p></li>
                </ul>
            </section>
        </div>
        <template #aside>
            <InfoCard title="How it works">
                <p>Approved offers appear on the public list of <a href="/partners" class="text-brand underline">partner journals</a>, in order of name.</p>
                <p v-if="supporting">Supporting members give you their code. Check it under "Discount codes", or let your website do it.</p>
                <p v-else>Members cannot use the discounts yet. They are planned for an optional supporting membership, which is not open. We tell you before it opens.</p>
                <p>Partners get no check mark, no better place in search and no member data.</p>
            </InfoCard>
        </template>
    </OrgWorkspace>
</template>
