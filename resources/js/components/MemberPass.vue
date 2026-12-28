<script setup>
// The member's ID, certificate and card in one panel, on Home and on the membership page. Not proof of identity.
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Avatar from './Avatar.vue';
import NavIcon from './NavIcon.vue';

const props = defineProps({ pass: { type: Object, required: true }, manage: Boolean });
const idLabel = computed(() => `${usePage().props.platform.settings.brand.short_name} ID`);
const active = computed(() => props.pass.status === 'active');
const profile = computed(() => props.pass.profile);
const shared = ref(null);
const share = async () => {
    const { url, visibility } = profile.value;
    if (visibility === 'private') {
        shared.value = 'private';
        return;
    }
    // Phones open their own share menu; elsewhere the link is copied.
    if (navigator.share && matchMedia('(pointer: coarse)').matches) {
        try {
            await navigator.share({ title: props.pass.name, url });
            shared.value = visibility === 'public' ? null : visibility;
        } catch (e) {
            if (e.name !== 'AbortError') shared.value = 'failed';
        }
        return;
    }
    try {
        await navigator.clipboard.writeText(url);
        shared.value = 'copied';
    } catch {
        shared.value = 'failed';
    }
};
const limited = computed(() => ({ members: 'Only signed-in members can open it.', connections: 'Only your connections can open it.' })[profile.value?.visibility]);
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
                <button v-if="profile" type="button" class="btn-outline-light" @click="share"><NavIcon name="share" class="size-4" />Share my profile</button>
                <Link v-if="!manage" href="/app/membership" class="btn-outline-light">All options</Link>
            </div>
            <div role="status" class="text-center text-sm sm:text-left" :class="{ 'mt-3': shared }">
                <p v-if="shared === 'private'">Nobody else can open your profile at the moment. <Link href="/app/profile/visibility" class="underline">Check who can see it</Link></p>
                <p v-else-if="shared === 'failed'">Could not share it. Your profile's address: <span class="break-all">{{ profile.url }}</span></p>
                <p v-else-if="shared"><template v-if="shared === 'copied'">Profile link copied. </template><template v-if="limited">{{ limited }} <Link href="/app/profile/visibility" class="underline">Change this</Link></template></p>
            </div>
        </div>
    </section>
</template>
