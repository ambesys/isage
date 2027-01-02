<script setup>
// The member's ID, certificate and card in one panel, on Home and on the membership page. Not proof of identity.
import { computed, ref } from 'vue';
import { Link, useHttp, usePage } from '@inertiajs/vue3';
import Avatar from './Avatar.vue';
import LinkedInAdd from './LinkedInAdd.vue';
import NavIcon from './NavIcon.vue';
import Popup from './Popup.vue';
import SharePost from './SharePost.vue';

const props = defineProps({ pass: { type: Object, required: true }, manage: Boolean }); // manage: the page below has the certificate and the card
const page = usePage();
const idLabel = computed(() => `${page.props.platform.settings.brand.short_name} ID`);
const active = computed(() => props.pass.status === 'active');
const message = ref('');
const linkedIn = ref(null);
const post = ref(null);
// Done once, so Home need not suggest it any more.
const http = useHttp({ kind: '', answer: 'end' });
const done = (kind) => { http.kind = kind; http.post('/app/membership/prompts').catch(() => {}); };
const links = computed(() => [
    props.pass.profile?.visibility === 'public' ? { label: 'Copy profile link', copied: 'Profile link copied.', url: props.pass.profile.url } : null,
    { label: 'Copy verification link', copied: 'Verification link copied.', url: props.pass.verify_url },
].filter(Boolean));
// Phones open their own share menu; elsewhere the link is copied.
const share = async ({ copied, url }) => {
    message.value = '';
    if (navigator.share && matchMedia('(pointer: coarse)').matches) {
        try {
            await navigator.share({ title: `${props.pass.name}, ${page.props.platform.settings.brand.short_name}`, url });
            return;
        } catch (e) {
            if (e.name === 'AbortError') return;
        }
    }
    try {
        await navigator.clipboard.writeText(url);
        message.value = copied;
    } catch {
        message.value = `Copy this address: ${url}`;
    }
};
</script>

<template>
    <section class="bar-dark rounded-card bg-brand p-2.5 text-white shadow-card" aria-labelledby="pass-h">
        <div class="relative overflow-hidden rounded-md border border-accent p-5 sm:p-7">
            <h2 id="pass-h" class="sr-only">Your membership</h2>
            <div class="flex flex-col items-center gap-5 text-center sm:flex-row sm:gap-7 sm:text-left">
                <Avatar :name="pass.name ?? ''" :src="pass.profile?.photo_url" size="xl" class="ring-2 ring-accent ring-offset-4 ring-offset-brand" />
                <div class="min-w-0 flex-1">
                    <p class="font-serif text-2xl font-semibold break-words sm:text-3xl">{{ pass.name }}</p>
                    <p class="mt-1 text-sm text-white/85">{{ pass.category }}<template v-if="pass.member_since"> · Member since {{ pass.member_since }}</template></p>
                    <p class="mt-4 text-xs font-semibold tracking-wide text-white/85">{{ idLabel }}</p>
                    <p v-if="pass.public_id" class="mt-0.5 font-mono text-2xl font-semibold tracking-wider whitespace-nowrap sm:text-3xl">{{ pass.public_id }}</p>
                    <p v-else class="mt-0.5 text-sm">Being set up. Confirm your e-mail address to receive it.</p>
                    <p v-if="pass.public_id && !active" class="mt-3 inline-block rounded-md bg-paper px-3 py-1 text-sm font-semibold text-bad">Membership status: {{ pass.status_label }}</p>
                </div>
                <img v-if="pass.seal_url && active" :src="pass.seal_url" alt="" class="hidden size-32 shrink-0 object-contain md:block" />
            </div>
            <div v-if="pass.public_id && (!manage || pass.linkedin)" class="mt-6 flex flex-wrap justify-center gap-2 border-t border-accent pt-5 *:grow *:px-3 sm:justify-start sm:*:grow-0 sm:*:px-4">
                <a v-if="pass.certificate_ulid && !manage" :href="`/app/membership/certificates/${pass.certificate_ulid}/download`" target="_blank" rel="noopener" class="btn-light"><NavIcon name="file-text" class="size-4" />Certificate<span class="sr-only"> (PDF), opens in a new window</span></a>
                <a v-if="pass.has_card && !manage" href="/app/membership/card/card" target="_blank" rel="noopener" class="btn-light"><NavIcon name="id" class="size-4" />Member card<span class="sr-only"> (PDF), opens in a new window</span></a>
                <template v-if="pass.linkedin">
                    <button type="button" class="btn-outline-light" @click="linkedIn.open()"><NavIcon name="linkedin" class="size-4" />Add credential to LinkedIn</button>
                    <button type="button" class="btn-outline-light" @click="post.open()"><NavIcon name="share" class="size-4" />Share a post</button>
                </template>
            </div>
            <p v-if="pass.public_id" class="mt-4 flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm sm:justify-start">
                <a :href="pass.verify_url" class="underline">Public verification page</a>
                <template v-if="active"><button v-for="l in links" :key="l.label" type="button" class="underline" @click="share(l)">{{ l.label }}</button></template>
                <Link v-if="!manage" href="/app/membership" class="underline">Membership &amp; certificates</Link>
            </p>
            <p role="status" class="text-center text-sm break-words sm:text-left" :class="{ 'mt-2': message }">{{ message }}</p>
        </div>
        <template v-if="pass.linkedin">
            <Popup ref="linkedIn" title="Add your credential to LinkedIn" icon="linkedin" wide><LinkedInAdd :linkedin="pass.linkedin" :certificate="pass.certificate_ulid" @added="done('linkedin'); linkedIn.close()" /></Popup>
            <Popup ref="post" title="Share your membership" icon="share" wide><SharePost :post="pass.linkedin.post" :certificate="pass.certificate_ulid" @shared="done('post')" /></Popup>
        </template>
    </section>
</template>
