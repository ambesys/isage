<script setup>
import { computed, ref } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import CertificateCard from '../../../components/CertificateCard.vue';
import NavIcon from '../../../components/NavIcon.vue';
import MemberPass from '../../../components/MemberPass.vue';
import CertificatePreview from '../../../components/CertificatePreview.vue';
import ReplaceCertificate from '../../../components/ReplaceCertificate.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ membership: Object, pass: Object, shareUrl: String, hasPhoto: Boolean });
const withPhoto = ref(true);
const cardUrl = (format) => `/app/membership/card/${format}${props.hasPhoto && !withPhoto.value ? '?photo=0' : ''}`;
const cardShown = ref(true);
const m = computed(() => props.membership);
const page = usePage();
const idLabel = computed(() => `${page.props.platform.settings.brand.short_name} ID`);
const form = useForm({ public_name_on_verify: m.value?.public_name_on_verify ?? false, show_title: m.value?.show_title ?? true });
const save = () => form.put(`/app/membership/${m.value.ulid}`, { preserveScroll: true });
</script>

<template>
    <AppLayout title="Membership &amp; certificates">
        <div v-if="!m" class="card text-sm text-ink-muted">
            <p>Your membership is being set up. Confirm your e-mail address to receive your {{ idLabel }}.</p>
        </div>

        <div v-else class="grid grid-cols-1 gap-6">
            <MemberPass :pass="pass" manage />

            <div class="grid gap-6 lg:grid-cols-2">
                <CertificateCard :membership="m" manage :share-url="shareUrl">
                    <template v-if="m.certificate" #picture><CertificatePreview :certificate="m.certificate.ulid" /></template>
                    <template #name><a href="/app/profile/edit/name" class="underline">Add your name in Latin letters to your profile</a>. We create the certificate once our staff have approved it.</template>
                    <template #note>{{ ' ' }}<a href="/app/profile/edit/name" class="text-brand underline">Wrong name?</a></template>
                    <ReplaceCertificate v-if="m.status === 'active' && m.certificate" class="mt-auto border-t border-line pt-3" :membership="m" />
                </CertificateCard>

                <section v-if="m.has_card" class="card flex flex-col gap-3" aria-labelledby="mcard-h">
                    <div v-if="cardShown" class="flex aspect-[1.414] items-center justify-center rounded-md bg-paper-alt p-4"><img :src="cardUrl('phone')" alt="The front of your membership card" class="max-h-full max-w-full rounded shadow-card" @error="cardShown = false" /></div>
                    <h2 id="mcard-h" class="text-xl font-semibold">Membership card</h2>
                    <p class="text-sm text-ink-muted">Your name, {{ idLabel }}, category and confirmed affiliations. The QR code opens your current status. It is not proof of identity.</p>
                    <div class="flex flex-wrap gap-2">
                        <a :href="cardUrl('card')" target="_blank" rel="noopener" class="btn-primary"><NavIcon name="id" class="size-4" />Open card (PDF)<span class="sr-only">, opens in a new window</span></a>
                        <a :href="cardUrl('phone')" target="_blank" rel="noopener" class="btn-secondary">For your phone<span class="sr-only">, a picture, opens in a new window</span></a>
                        <a :href="cardUrl('a4')" target="_blank" rel="noopener" class="btn-secondary">To print on A4<span class="sr-only">, to cut out and fold, opens in a new window</span></a>
                    </div>
                    <div class="mt-auto border-t border-line pt-3 text-sm text-ink-muted">
                        <label v-if="hasPhoto" class="flex items-center gap-2"><input v-model="withPhoto" type="checkbox" /> Show my profile photo</label>
                        <p v-else>The card shows your initials. <a href="/app/profile/edit/photo" class="text-brand underline">Add a photo</a></p>
                    </div>
                </section>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <section class="card" aria-labelledby="set-h">
                    <h2 id="set-h" class="text-xl font-semibold">How your name is shown</h2>
                    <form class="mt-4 space-y-4" @submit.prevent="save">
                        <div>
                            <Field v-model="form.public_name_on_verify" type="checkbox" label="Show my name when someone looks up my ID" />
                            <p class="mt-1 pl-6 text-sm text-ink-muted">When this is off, they only see that the membership is valid. A certificate's QR code or verification code always shows the name printed on it.</p>
                        </div>
                        <Field v-if="m.checked_title" v-model="form.show_title" type="checkbox" :label="`Show my title (${m.checked_title}) on my certificate and card`" />
                        <p v-else class="text-sm text-ink-muted">Dr. or Prof. appears on your certificate and card once we have checked it. <a href="/app/profile/verification/new" class="text-brand underline">Ask for a check</a></p>
                        <button class="btn-primary" :disabled="form.processing">Save</button>
                    </form>
                </section>

                <section class="card" aria-labelledby="know-h">
                    <h2 id="know-h" class="text-xl font-semibold">Good to know</h2>
                    <dl class="mt-4 space-y-3 text-sm text-ink-muted">
                        <div><dt class="font-semibold text-ink">{{ idLabel }}</dt><dd>Identifies you and never changes.</dd></div>
                        <div><dt class="font-semibold text-ink">Verification code</dt><dd>Identifies one certificate. It changes only if you replace the certificate.</dd></div>
                        <div><dt class="font-semibold text-ink">What membership means</dt><dd>It confirms registration only and is not an academic qualification. <a href="/membership" class="text-brand underline">How membership works</a></dd></div>
                    </dl>
                    <details v-if="m.history.length" class="mt-4 border-t border-line pt-3 text-sm text-ink-muted">
                        <summary class="cursor-pointer text-brand underline">Membership history</summary>
                        <ul class="mt-2 space-y-1">
                            <li v-for="(h, i) in m.history" :key="i"><span class="text-ink-subtle">{{ h.at }}</span> · {{ h.to }} ({{ h.reason }})</li>
                        </ul>
                    </details>
                </section>
            </div>
        </div>
    </AppLayout>
</template>
