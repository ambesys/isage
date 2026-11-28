<script setup>
import { useForm, router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ membership: Object, manage: Boolean, organization: Object, shareUrl: String });
const m = props.membership;
const form = useForm({
    public_name_on_verify: m?.public_name_on_verify ?? false,
    certificate_name_latin: m?.certificate_name_latin ?? '',
});
const regen = useForm({});
const save = () => form.put(`/app/membership/${m.ulid}`, { preserveScroll: true });
const regenerate = () => regen.post(`/app/membership/${m.ulid}/regenerate`, { preserveScroll: true });
const share = () => router.post(`/app/membership/certificates/${m.certificate.ulid}/share`, {}, { preserveScroll: true });
const tone = (s) => ({ active: 'text-ok border-ok', revoked: 'text-bad border-bad', closed: 'text-bad border-bad' })[s] ?? 'text-warn border-warn';
</script>

<template>
    <AppLayout :title="organization ? `${organization.name}: membership` : 'Membership'">
        <div v-if="!m" class="card max-w-2xl text-sm text-ink-muted">
            <p v-if="organization">This organization receives a membership number once its claim has been approved.</p>
            <p v-else>Your membership is being set up. Confirm your e-mail address to receive your membership number.</p>
        </div>

        <div v-else class="grid max-w-4xl gap-6">
            <section class="card" aria-labelledby="card-h">
                <h2 id="card-h" class="sr-only">Membership details</h2>
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="eyebrow">Membership number</p>
                        <p class="mt-1 font-mono text-2xl font-semibold">{{ m.number ?? 'Pending' }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ m.category }} ({{ m.code }})<span v-if="m.activated_at"> · member since {{ m.activated_at }}</span></p>
                    </div>
                    <span class="inline-flex rounded-full border px-3 py-1 text-sm font-semibold" :class="tone(m.status)">{{ m.status }}</span>
                </div>
                <p v-if="m.verify_url" class="mt-4 text-sm">Public verification page: <a :href="m.verify_url" class="break-all text-brand underline">{{ m.verify_url }}</a></p>
            </section>

            <section class="card space-y-3" aria-labelledby="cert-h">
                <h2 id="cert-h" class="text-xl font-semibold">Certificate</h2>
                <p v-if="m.needs_printable_name" role="alert" class="text-sm text-warn">
                    The name uses a writing system our PDF generator cannot print correctly. Add the name in Latin letters below and we will create the certificate. The verification page always shows the name as entered.
                </p>
                <template v-if="m.certificate">
                    <p class="text-sm text-ink-muted">Certificate <span class="font-mono">{{ m.certificate.ulid }}</span>, issued {{ m.certificate.issued_at }} to <strong>{{ m.certificate.name }}</strong>.</p>
                    <p v-if="m.certificate.outdated" class="text-sm text-warn">A newer certificate design is available. You can create a new certificate below.</p>
                    <div class="flex flex-wrap gap-2">
                        <a v-if="m.certificate.ready" :href="`/app/membership/certificates/${m.certificate.ulid}/download`" class="btn-primary">Download PDF</a>
                        <span v-else class="text-sm text-ink-muted">The PDF is being generated. Refresh in a minute.</span>
                        <button v-if="manage && m.certificate.ready" type="button" class="btn-secondary" @click="share">Create 7-day share link</button>
                    </div>
                    <p v-if="shareUrl" class="break-all rounded-md bg-paper-alt p-3 font-mono text-xs">{{ shareUrl }}</p>
                </template>
                <p v-else-if="m.status === 'active' && !m.needs_printable_name" class="text-sm text-ink-muted">Your certificate is being prepared.</p>
                <div v-if="manage && m.status === 'active'" class="border-t border-line pt-3">
                    <button type="button" class="btn-secondary" :disabled="regen.processing || m.regenerations_left === 0" @click="regenerate">Create a new certificate</button>
                    <p class="mt-1 text-xs text-ink-subtle">{{ m.regenerations_left }} left in the current 30-day period. The previous certificate will show as "replaced" when scanned.</p>
                    <p v-if="regen.errors.certificate" class="text-sm text-bad">{{ regen.errors.certificate }}</p>
                </div>
            </section>

            <section v-if="manage" class="card" aria-labelledby="set-h">
                <h2 id="set-h" class="text-xl font-semibold">Verification page and printed name</h2>
                <form class="mt-4 space-y-4" @submit.prevent="save">
                    <template v-if="!organization">
                        <Field v-model="form.public_name_on_verify" type="checkbox" label="Show my name on the public verification page" />
                        <p class="-mt-3 text-sm text-ink-muted">Off by default. When off, people who type your number only see that the membership is valid. People who scan the QR code on your certificate always see the name printed on it.</p>
                    </template>
                    <Field v-model="form.certificate_name_latin" label="Name on certificate in Latin letters (optional)" :maxlength="200" :error="form.errors.certificate_name_latin || form.errors.certificate"
                        help="Only needed if the name uses a script such as Arabic, Devanagari, Chinese or Japanese. Changing it creates a new certificate." />
                    <button class="btn-primary" :disabled="form.processing">Save</button>
                </form>
            </section>

            <section v-if="m.history.length" class="card" aria-labelledby="hist-h">
                <h2 id="hist-h" class="text-xl font-semibold">History</h2>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="(h, i) in m.history" :key="i"><span class="text-ink-subtle">{{ h.at }}</span> · {{ h.to }} <span class="text-ink-muted">({{ h.reason }})</span></li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
