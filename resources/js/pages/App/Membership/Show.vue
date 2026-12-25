<script setup>
import { computed } from 'vue';
import { useForm, usePage, router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ membership: Object, manage: Boolean, organization: Object, shareUrl: String });
const m = props.membership;
const page = usePage();
const idLabel = computed(() => `${page.props.platform.settings.brand.short_name} ID`);
const form = useForm({
    public_name_on_verify: m?.public_name_on_verify ?? false,
    certificate_name_latin: m?.certificate_name_latin ?? '',
});
const regen = useForm({});
const save = () => form.put(`/app/membership/${m.ulid}`, { preserveScroll: true });
const rebuild = () => regen.post(`/app/membership/${m.ulid}/rebuild`, { preserveScroll: true });
const replace = () => {
    if (confirm('Replace this certificate? Every copy you have shared will show "replaced".')) regen.post(`/app/membership/${m.ulid}/replace`, { preserveScroll: true });
};
const share = () => router.post(`/app/membership/certificates/${m.certificate.ulid}/share`, {}, { preserveScroll: true });
const tone = (s) => ({ active: 'text-ok border-ok', revoked: 'text-bad border-bad', closed: 'text-bad border-bad' })[s] ?? 'text-warn border-warn';
</script>

<template>
    <AppLayout :title="organization ? `${organization.name}: membership` : 'Membership'">
        <div v-if="!m" class="card text-sm text-ink-muted">
            <p v-if="organization">This organization receives its {{ idLabel }} once its claim has been approved.</p>
            <p v-else>Your membership is being set up. Confirm your e-mail address to receive your {{ idLabel }}.</p>
        </div>

        <div v-else class="grid grid-cols-1 gap-6">
            <section class="card" aria-labelledby="card-h">
                <h2 id="card-h" class="sr-only">Membership details</h2>
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="eyebrow normal-case">{{ idLabel }}</p>
                        <p class="mt-1 font-mono text-2xl font-semibold">{{ m.public_id ?? 'Pending' }}</p>
                        <p class="mt-1 text-sm text-ink-muted">{{ m.category }}<span v-if="m.activated_at"> · member since {{ m.activated_at }}</span></p>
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
                    <p class="text-sm text-ink-muted">Certificate ID <span class="font-mono">{{ m.certificate.public_id }}</span>, issued {{ m.certificate.issued_at }} to <strong>{{ m.certificate.name }}</strong>.</p>
                    <p v-if="m.certificate.outdated" class="text-sm text-warn">A newer certificate design is available. Rebuild your certificate below to use it.</p>
                    <div class="flex flex-wrap gap-2">
                        <a v-if="m.certificate.ready" :href="`/app/membership/certificates/${m.certificate.ulid}/download`" class="btn-primary">Download PDF</a>
                        <span v-else class="text-sm text-ink-muted">The PDF is being generated. Refresh in a minute.</span>
                        <button v-if="manage && m.certificate.ready" type="button" class="btn-secondary" @click="share">Create 7-day share link</button>
                    </div>
                    <p v-if="shareUrl" class="break-all rounded-md bg-paper-alt p-3 font-mono text-xs">{{ shareUrl }}</p>
                </template>
                <p v-else-if="m.status === 'active' && !m.needs_printable_name" class="text-sm text-ink-muted">Your certificate is being prepared.</p>
                <div v-if="manage && m.status === 'active'" class="border-t border-line pt-3">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="btn-secondary" :disabled="regen.processing || m.regenerations_left === 0" @click="rebuild">Rebuild</button>
                        <button v-if="m.certificate" type="button" class="btn-secondary" :disabled="regen.processing || m.regenerations_left === 0" @click="replace">Replace</button>
                    </div>
                    <p class="mt-2 text-xs text-ink-subtle"><strong>Rebuild</strong> updates the name and design; the ID, issue date and QR code stay the same. <strong>Replace</strong> gives you a new ID and cancels every copy of the old certificate. {{ m.regenerations_left }} left in the current 30-day period.</p>
                    <p v-if="regen.errors.certificate" class="text-sm text-bad">{{ regen.errors.certificate }}</p>
                </div>
            </section>

            <section v-if="manage" class="card" aria-labelledby="set-h">
                <h2 id="set-h" class="text-xl font-semibold">Verification page and printed name</h2>
                <form class="mt-4 max-w-form space-y-4" @submit.prevent="save">
                    <template v-if="!organization">
                        <Field v-model="form.public_name_on_verify" type="checkbox" label="Show my name on the public verification page" />
                        <p class="-mt-3 text-sm text-ink-muted">Off by default. When off, people who look up your {{ idLabel }} only see that the membership is valid. People who scan the QR code or enter the ID of your certificate always see the name printed on it.</p>
                    </template>
                    <Field v-model="form.certificate_name_latin" label="Name on certificate in Latin letters (optional)" :maxlength="200" :error="form.errors.certificate_name_latin || form.errors.certificate"
                        help="Only needed if the name uses a script such as Arabic, Devanagari, Chinese or Japanese. Changing it rebuilds your certificate." />
                    <button class="btn-primary" :disabled="form.processing">Save</button>
                </form>
            </section>
        </div>
        <template #aside>
            <InfoCard title="Your two IDs">
                <p><strong class="text-ink">{{ idLabel }}:</strong> permanent. It identifies {{ organization ? 'the organization' : 'you' }} and never changes.</p>
                <p><strong class="text-ink">Certificate ID:</strong> identifies one certificate. Its QR code opens the current status.</p>
            </InfoCard>
            <InfoCard title="What it means"><p>Membership confirms registration only. It is not an academic qualification. <a href="/membership" class="text-brand underline">How membership works</a></p></InfoCard>
            <section v-if="m?.history.length" class="card" aria-labelledby="hist-h">
                <h2 id="hist-h" class="eyebrow">History</h2>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="(h, i) in m.history" :key="i"><span class="text-ink-subtle">{{ h.at }}</span> · {{ h.to }} <span class="text-ink-muted">({{ h.reason }})</span></li>
                </ul>
            </section>
        </template>
    </AppLayout>
</template>
