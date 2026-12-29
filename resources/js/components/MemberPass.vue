<script setup>
// The member's ID, certificate and card in one panel, on Home and on the membership page. Not proof of identity.
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Avatar from './Avatar.vue';
import NavIcon from './NavIcon.vue';

const props = defineProps({ pass: { type: Object, required: true }, manage: Boolean });
const page = usePage();
const idLabel = computed(() => `${page.props.platform.settings.brand.short_name} ID`);
const active = computed(() => props.pass.status === 'active');
const open = ref(false);
const message = ref('');
const linkedIn = ref(false);
const posting = ref(false);
const post = ref('');
const picture = ref(null); // { blob, src, name }
const drawing = ref(false);
const links = computed(() => [
    props.pass.profile?.visibility === 'public' ? { label: 'My profile', copied: 'Profile link copied.', icon: 'user', url: props.pass.profile.url } : null,
    { label: 'Verification link', copied: 'Verification link copied.', icon: 'circle-check', url: props.pass.verify_url },
].filter(Boolean));
// Phones open their own share menu; elsewhere the link is copied.
const share = async ({ copied, url }) => {
    message.value = '';
    linkedIn.value = posting.value = false;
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
const addToLinkedIn = () => {
    message.value = '';
    linkedIn.value = true;
    posting.value = false;
};
const writePost = () => {
    message.value = '';
    linkedIn.value = false;
    posting.value = !posting.value;
    post.value ||= props.pass.linkedin.post.text;
    if (posting.value) drawPicture();
};
const drawPicture = async () => {
    if (picture.value || drawing.value) return;
    drawing.value = true;
    try {
        const { certificateImage } = await import('../certificateImage.js');
        const blob = await certificateImage(`/app/membership/certificates/${props.pass.certificate_ulid}/download`);
        const src = await new Promise((done) => { const r = new FileReader(); r.onload = () => done(r.result); r.readAsDataURL(blob); });
        picture.value = { blob, src, name: 'membership-certificate.png' };
    } catch {
        picture.value = null; // the text and the PDF still work
    }
    drawing.value = false;
};
const canShareFile = computed(() => {
    if (!picture.value || !navigator.canShare || !matchMedia('(pointer: coarse)').matches) return false;
    return navigator.canShare({ files: [new File([picture.value.blob], picture.value.name, { type: 'image/png' })] });
});
const sharePicture = async () => {
    try {
        await navigator.share({ text: post.value, files: [new File([picture.value.blob], picture.value.name, { type: 'image/png' })] });
    } catch (e) {
        if (e.name !== 'AbortError') message.value = 'Sharing did not work. Save the picture instead.';
    }
};
const copyPicture = async () => {
    try {
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': picture.value.blob })]);
        message.value = 'Picture copied. Paste it into your post on LinkedIn.';
    } catch {
        message.value = 'Your browser did not copy the picture. Save it instead and add it to your post.';
    }
};
// A real link opens LinkedIn, so no browser blocks it as a popup. LinkedIn accepts only the address, not the text.
const copyPost = async () => {
    try {
        await navigator.clipboard.writeText(post.value);
        message.value = 'Text copied. Paste it into your post on LinkedIn.';
    } catch {
        message.value = 'Your browser did not copy the text. Select it above and copy it yourself.';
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
            <div v-if="pass.public_id" class="mt-6 flex flex-wrap justify-center gap-2 border-t border-accent pt-5 *:grow *:px-3 sm:justify-start sm:*:grow-0 sm:*:px-4">
                <a v-if="pass.certificate_ulid" :href="`/app/membership/certificates/${pass.certificate_ulid}/download`" target="_blank" rel="noopener" class="btn-light"><NavIcon name="file-text" class="size-4" />Certificate<span class="sr-only"> (PDF), opens in a new window</span></a>
                <a v-if="pass.has_card" href="/app/membership/card/card" target="_blank" rel="noopener" class="btn-light"><NavIcon name="id" class="size-4" />Member card<span class="sr-only"> (PDF), opens in a new window</span></a>
                <button v-if="active" type="button" class="btn-outline-light" :aria-expanded="open" aria-controls="pass-share" @click="open = !open"><NavIcon name="share" class="size-4" />Share</button>
            </div>
            <div v-show="open && active" id="pass-share" class="mt-3 rounded-md bg-paper p-2 text-sm text-ink">
                <ul class="grid gap-1 sm:flex sm:flex-wrap">
                    <li v-for="l in links" :key="l.label"><button type="button" class="flex min-h-11 w-full items-center gap-2 rounded px-3 font-semibold text-brand hover:bg-paper-alt" @click="share(l)"><NavIcon :name="l.icon" class="size-4" />{{ l.label }}</button></li>
                    <li v-if="pass.linkedin"><a :href="pass.linkedin.url" target="_blank" rel="noopener noreferrer" class="flex min-h-11 w-full items-center gap-2 rounded px-3 font-semibold text-brand hover:bg-paper-alt" @click="addToLinkedIn"><NavIcon name="linkedin" class="size-4" />Add to LinkedIn<span class="sr-only">, opens in a new window</span></a></li>
                    <li v-if="pass.linkedin"><button type="button" class="flex min-h-11 w-full items-center gap-2 rounded px-3 font-semibold text-brand hover:bg-paper-alt" :aria-expanded="posting" aria-controls="pass-post" @click="writePost"><NavIcon name="linkedin" class="size-4" />Post on LinkedIn</button></li>
                </ul>
                <div v-if="posting && pass.linkedin" id="pass-post" class="space-y-3 border-t border-line px-3 py-3">
                    <label for="pass-post-text" class="block font-semibold">Your post. Change it as you like.</label>
                    <textarea id="pass-post-text" v-model="post" rows="9" class="block w-full max-w-form rounded-md border border-line px-3 py-2"></textarea>
                    <a :href="pass.linkedin.post.url" target="_blank" rel="noopener noreferrer" class="btn-primary" @click="copyPost">Copy the text and open LinkedIn<span class="sr-only">, opens in a new window</span></a>
                    <p v-if="drawing" class="text-ink-muted">Preparing a picture of your certificate…</p>
                    <div v-if="picture" class="space-y-3 border-t border-line pt-3">
                        <p class="font-semibold">Add a picture of your certificate</p>
                        <img :src="picture.src" alt="Your certificate" class="w-full max-w-sm rounded border border-line" />
                        <div class="flex flex-wrap gap-2">
                            <button v-if="canShareFile" type="button" class="btn-secondary" @click="sharePicture">Share picture and text</button>
                            <button type="button" class="btn-secondary" @click="copyPicture">Copy the picture</button>
                            <a :href="picture.src" :download="picture.name" class="btn-secondary">Save the picture</a>
                        </div>
                        <p class="max-w-form text-ink-muted">Paste the text first, then come back, copy the picture and paste it too. If LinkedIn shows a preview of the link, you may have to close it first.</p>
                    </div>
                </div>
                <p role="status" class="px-3 break-words" :class="{ 'py-2': message }">{{ message }}</p>
                <div v-if="linkedIn" class="border-t border-line px-3 py-3">
                    <p class="text-ink-muted">If LinkedIn's form is empty, copy these details into it:</p>
                    <dl class="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-[auto_1fr]">
                        <template v-for="(value, label) in pass.linkedin?.details" :key="label"><dt class="text-ink-subtle">{{ label }}</dt><dd class="font-semibold break-all">{{ value }}</dd></template>
                    </dl>
                </div>
            </div>
            <p v-if="pass.public_id" class="mt-4 flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm sm:justify-start">
                <a :href="pass.verify_url" class="underline">Public verification page</a>
                <Link v-if="!manage" href="/app/membership" class="underline">Membership &amp; certificates</Link>
            </p>
        </div>
    </section>
</template>
