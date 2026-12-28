<script setup>
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import CertificateCard from '../../../components/CertificateCard.vue';
import InfoCard from '../../../components/InfoCard.vue';
import NavIcon from '../../../components/NavIcon.vue';
import ReplaceCertificate from '../../../components/ReplaceCertificate.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ membership: Object, shareUrl: String, hasPhoto: Boolean });
const withPhoto = ref(true);
const cardUrl = (format) => `/app/membership/card/${format}${props.hasPhoto && !withPhoto.value ? '?photo=0' : ''}`;
const m = computed(() => props.membership);
const page = usePage();
const idLabel = computed(() => `${page.props.platform.settings.brand.short_name} ID`);
const form = useForm({ public_name_on_verify: m.value?.public_name_on_verify ?? false });
const save = () => form.put(`/app/membership/${m.value.ulid}`, { preserveScroll: true });
const tone = (s) => ({ active: 'text-ok border-ok', revoked: 'text-bad border-bad', closed: 'text-bad border-bad' })[s] ?? 'text-warn border-warn';
</script>

<template>
    <AppLayout title="Membership &amp; certificates">
        <div v-if="!m" class="card text-sm text-ink-muted">
            <p>Your membership is being set up. Confirm your e-mail address to receive your {{ idLabel }}.</p>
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

            <CertificateCard :membership="m" manage :share-url="shareUrl">
                <template #name><a href="/app/profile/basics#h-name" class="underline">Add your name in Latin letters to your profile</a>. We create the certificate once our staff have approved it.</template>
                <template #note> Titles such as Dr. or Prof. are not printed. Is the name wrong? <a href="/app/profile/basics#h-name" class="text-brand underline">Ask for a change</a>.</template>
                <ReplaceCertificate v-if="m.status === 'active' && m.certificate" class="border-t border-line pt-3" :membership="m" />
            </CertificateCard>

            <section v-if="m.has_card" class="card space-y-3" aria-labelledby="mcard-h">
                <h2 id="mcard-h" class="text-xl font-semibold">Membership card</h2>
                <p class="text-sm text-ink-muted">Shows your name, {{ idLabel }}, category, and your latest confirmed affiliation. The back lists up to three. The QR code opens your current status. It is not proof of identity.</p>
                <label v-if="hasPhoto" class="flex items-center gap-2 text-sm"><input v-model="withPhoto" type="checkbox" /> Show my profile photo</label>
                <p v-else class="text-sm text-ink-muted">Without a photo, the card shows your initials. To add one, upload it to <a href="/app/profile/basics#h-photo" class="text-brand underline">your profile</a> first.</p>
                <div class="flex flex-wrap gap-2">
                    <a :href="cardUrl('card')" target="_blank" rel="noopener" class="btn-primary"><NavIcon name="id" class="size-4" />Open card (PDF)<span class="sr-only">, opens in a new window</span></a>
                    <a :href="cardUrl('phone')" target="_blank" rel="noopener" class="btn-secondary">Picture for your phone (PNG)<span class="sr-only">, opens in a new window</span></a>
                    <a :href="cardUrl('a4')" target="_blank" rel="noopener" class="btn-secondary">A4 page to print, cut out and fold<span class="sr-only">, opens in a new window</span></a>
                </div>
            </section>

            <section class="card" aria-labelledby="set-h">
                <h2 id="set-h" class="text-xl font-semibold">Verification page</h2>
                <form class="mt-4 max-w-form space-y-4" @submit.prevent="save">
                    <Field v-model="form.public_name_on_verify" type="checkbox" label="Show my name on the public verification page" />
                    <p class="-mt-3 text-sm text-ink-muted">Off by default. When off, people who look up your {{ idLabel }} only see that the membership is valid. People who scan a certificate's QR code or enter its verification code always see the name printed on it.</p>
                    <button class="btn-primary" :disabled="form.processing">Save</button>
                </form>
            </section>
        </div>
        <template #aside>
            <InfoCard title="Your ID and your code">
                <p><strong class="text-ink">{{ idLabel }}:</strong> permanent. It identifies you and never changes.</p>
                <p><strong class="text-ink">Verification code:</strong> identifies one certificate, and changes only if you replace it with a new ID. Its QR code opens the current status.</p>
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
