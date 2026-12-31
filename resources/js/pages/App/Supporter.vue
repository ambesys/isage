<script setup>
import { computed } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { ask } from '../../ask.js';
import AppLayout from '../../layouts/AppLayout.vue';
import InfoCard from '../../components/InfoCard.vue';
import Field from '../../components/Field.vue';

const props = defineProps({ plans: Array, running: Object, payments: Array });
const memberId = computed(() => usePage().props.memberId);
const labels = { reported: 'We are checking it', confirmed: 'Confirmed', declined: 'Not confirmed', ended: 'Ended' };
const form = useForm({ plan: props.plans[0]?.key ?? '', reference: '' });
const send = () => form.post('/app/supporter', { preserveScroll: true, onSuccess: () => form.reset('reference') });
const code = useForm({});
const replace = async () => (await ask('Get a new code?\nThe old code stops working at once.', 'Get a new code', { danger: true })) && code.post('/app/supporter/code', { preserveScroll: true });
</script>

<template>
    <AppLayout title="Supporting membership">
        <div class="grid grid-cols-1 gap-6">
            <section v-if="running" class="card" aria-labelledby="code-h">
                <p class="eyebrow">{{ running.plan }}{{ running.until ? `, until ${running.until}` : '' }}</p>
                <h2 id="code-h" class="mt-1 text-xl font-semibold">Your discount code</h2>
                <p class="mt-2 select-all break-all font-mono text-2xl font-semibold text-brand">{{ running.code }}</p>
                <p class="mt-2 max-w-reading text-sm text-ink-muted">Give it to a <a href="/partners" class="text-brand underline">partner journal</a> when you pay its publication fee. The code is personal, so please do not share it.</p>
                <button type="button" class="btn-secondary mt-3" :disabled="code.processing" @click="replace">Get a new code</button>
            </section>
            <template v-if="plans.length">
                <section class="card" aria-labelledby="pay-h">
                    <h2 id="pay-h" class="text-xl font-semibold">{{ running ? 'Renew' : '1. Pay with PayPal' }}</h2>
                    <p v-if="memberId" class="mt-2 text-sm">PayPal asks for your member ID: <strong class="select-all font-mono">{{ memberId }}</strong></p>
                    <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                        <li v-for="p in plans" :key="p.key" class="rounded-md border border-line p-4">
                            <p class="font-semibold">{{ p.name }}</p>
                            <p class="text-2xl font-semibold text-brand">US${{ p.price }}</p>
                            <p class="mt-1 text-sm text-ink-muted">{{ p.key === 'life' ? 'Paid once.' : 'For 12 months. It does not renew by itself.' }}</p>
                            <a :href="p.url" target="_blank" rel="noopener noreferrer" class="btn-primary mt-3">Pay US${{ p.price }}<span class="sr-only"> at PayPal, opens in a new window</span></a>
                        </li>
                    </ul>
                    <p class="mt-3 text-sm text-ink-muted">By paying you accept the <a href="/terms#supporting-membership" class="text-brand underline">terms</a>, with a full refund within 14 days if you have not used the discount.</p>
                </section>
                <section class="card" aria-labelledby="told-h">
                    <h2 id="told-h" class="text-xl font-semibold">{{ running ? 'Tell us that you paid' : '2. Tell us that you paid' }}</h2>
                    <form class="mt-4 max-w-form space-y-4" @submit.prevent="send">
                        <Field v-model="form.plan" type="select" label="What did you pay for?" required :options="plans.map((p) => ({ value: p.key, label: `${p.name}, US$${p.price}` }))" :error="form.errors.plan" />
                        <Field v-model="form.reference" label="PayPal transaction ID" required :maxlength="20" autocomplete="off" :error="form.errors.reference" help="17 letters and digits, in the e-mail from PayPal." />
                        <button class="btn-primary" :disabled="form.processing">Send</button>
                    </form>
                </section>
            </template>
            <section v-if="payments.length" class="card" aria-labelledby="list-h">
                <h2 id="list-h" class="text-xl font-semibold">Your payments</h2>
                <ul class="mt-3 divide-y divide-line text-sm">
                    <li v-for="p in payments" :key="p.ulid" class="break-words py-3"><strong>{{ p.plan }}</strong> · {{ labels[p.status] }}<template v-if="p.from"> · {{ p.from }}{{ p.until ? ` to ${p.until}` : ', no end date' }}</template><span class="block text-ink-muted">{{ p.reference }}, sent {{ p.on }}</span><span v-if="p.reason" class="block text-ink-muted">{{ p.reason }}</span></li>
                </ul>
            </section>
        </div>
        <template #aside>
            <InfoCard title="Optional">
                <p>Your profile, ID, certificate and checks are free, with or without support.</p>
                <p>For a refund, <a href="/contact?topic=help" class="text-brand underline">write to us</a> with the transaction ID.</p>
            </InfoCard>
        </template>
    </AppLayout>
</template>
