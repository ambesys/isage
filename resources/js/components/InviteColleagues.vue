<script setup>
// The member sends the link themselves. We never ask for a colleague's address.
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import NavIcon from './NavIcon.vue';

const props = defineProps({ invitation: { type: Object, required: true } });
const brand = usePage().props.platform.settings.brand;
const text = `I am a member of ${brand.name}, a free network for researchers, teachers and students. You get an academic profile and a membership certificate that anyone can check. You can join here:`;
const mail = computed(() => `mailto:?subject=${encodeURIComponent(`Join me on ${brand.name}`)}&body=${encodeURIComponent(`${text}\n\n${props.invitation.url}\n`)}`);
const canShare = Boolean(navigator.share) && matchMedia('(pointer: coarse)').matches;
const message = ref('');
const copy = async () => {
    try {
        await navigator.clipboard.writeText(props.invitation.url);
        message.value = 'Link copied.';
    } catch {
        message.value = 'Your browser did not copy the link. Select it above and copy it yourself.';
    }
};
const share = async () => {
    try {
        await navigator.share({ title: `Join me on ${brand.name}`, text, url: props.invitation.url });
    } catch (e) {
        if (e.name !== 'AbortError') copy();
    }
};
</script>

<template>
    <section class="card scroll-mt-24" aria-labelledby="invite">
        <h2 id="invite" class="scroll-mt-24 text-xl font-semibold">Invite colleagues</h2>
        <p class="mt-1 max-w-reading text-sm text-ink-muted">Send this link to people you know. Membership is free. Whoever opens it sees your name.</p>
        <p class="mt-3 rounded-md border border-line bg-paper-alt px-3 py-2 text-sm font-semibold break-all select-all">{{ invitation.url }}</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <button type="button" class="btn-primary" @click="copy">Copy link</button>
            <button v-if="canShare" type="button" class="btn-secondary" @click="share"><NavIcon name="share" class="size-4" />Share</button>
            <a :href="mail" class="btn-secondary">Write an e-mail</a>
        </div>
        <p role="status" class="text-sm" :class="{ 'mt-2': message }">{{ message }}</p>
        <p v-if="invitation.joined" class="mt-3 text-sm"><strong>{{ invitation.joined.toLocaleString('en') }}</strong> joined through your link. Other members do not see this number, and we do not tell you who they are.</p>
        <p class="mt-3 text-sm text-ink-muted">We like to thank members who invite colleagues. We name you only if you <Link href="/app/settings/privacy#h-thanks" class="text-brand underline">allow it in your settings</Link>.</p>
    </section>
</template>
