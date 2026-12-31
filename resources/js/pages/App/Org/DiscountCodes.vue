<script setup>
import { useForm } from '@inertiajs/vue3';
import { ask } from '../../../ask.js';
import OrgWorkspace from '../../../components/OrgWorkspace.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ workspace: Object, access: Object, newKey: String, result: Object, address: String });
const base = `/app/org/${props.workspace.ulid}/discount-codes`;
const form = useForm({ code: '' });
const making = useForm({});
const make = async () => (!props.access.exists || (await ask('Make a new key?\nThe old key stops working at once.', 'Make a new key', { danger: true }))) && making.post(`${base}/key`, { preserveScroll: true });
</script>

<template>
    <OrgWorkspace :workspace="workspace" tab="Discount codes">
        <div class="grid grid-cols-1 gap-6">
            <section class="card" aria-labelledby="check-h">
                <h2 id="check-h" class="text-xl font-semibold">Check a code</h2>
                <form class="mt-4 max-w-form space-y-4" @submit.prevent="form.post(base, { preserveScroll: true })">
                    <Field v-model="form.code" label="Discount code from the author" required :maxlength="40" autocomplete="off" :error="form.errors.code" />
                    <button class="btn-primary" :disabled="form.processing">Check</button>
                </form>
                <p v-if="result" role="status" class="mt-4 font-semibold" :class="result.valid ? 'text-ok' : 'text-bad'">{{ result.valid ? `Valid. Give ${result.discount_percent}% off.` : 'Not valid. The code is wrong, or the support has ended.' }}</p>
            </section>
            <section class="card" aria-labelledby="key-h">
                <h2 id="key-h" class="text-xl font-semibold">Check codes from your website</h2>
                <p class="mt-1 max-w-reading text-sm text-ink-muted">For your developer: your payment page can ask us, so that the discount is applied by itself.</p>
                <div v-if="newKey" role="status" class="mt-4 rounded-md border-l-4 border-warn bg-paper-alt px-4 py-3 text-sm">
                    <p class="font-semibold">Copy this key now. We show it only once.</p>
                    <p class="mt-1 select-all break-all font-mono">{{ newKey }}</p>
                    <p class="mt-1">Keep it on your server, never in a web page.</p>
                </div>
                <p v-else-if="access.exists" class="mt-3 text-sm">You have a key. {{ access.used ? `Last used ${access.used}.` : 'It has not been used yet.' }}</p>
                <button type="button" class="btn-secondary mt-3" :disabled="making.processing" @click="make">{{ access.exists ? 'Make a new key' : 'Make a key' }}</button>
                <pre class="mt-4 overflow-x-auto rounded-md bg-paper-alt p-4 text-xs" tabindex="0">POST {{ address }}
Authorization: Bearer YOUR_KEY
Accept: application/json

code=ABCD-EFGH-JKMN

Answer: {"valid": true, "discount_percent": 20}</pre>
            </section>
        </div>
        <template #aside>
            <InfoCard title="What you learn">
                <p>Only whether the code is valid, and your own discount. We do not tell you who the member is.</p>
                <p>A code can be used for more than one article, unless your conditions say otherwise.</p>
            </InfoCard>
        </template>
    </OrgWorkspace>
</template>
