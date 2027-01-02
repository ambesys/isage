<script setup>
// A ready-made post about the membership, with a picture of the certificate.
// These are plain links: nothing of a social network loads here, and only the member sends the post.
import { computed, ref } from 'vue';
import CertificatePicture from './CertificatePicture.vue';
import NavIcon from './NavIcon.vue';

const props = defineProps({ post: { type: Object, required: true }, certificate: { type: String, required: true } });
const emit = defineEmits(['shared']);
const text = ref(props.post.text);
const message = ref('');

const encode = encodeURIComponent;
// X has room for a short text only.
const short = computed(() => (text.value === props.post.text ? props.post.short : text.value));
const sites = computed(() => [
    { name: 'LinkedIn', icon: 'linkedin', url: `https://www.linkedin.com/sharing/share-offsite/?url=${encode(props.post.url)}`, paste: true },
    { name: 'Facebook', icon: 'facebook', url: `https://www.facebook.com/sharer/sharer.php?u=${encode(props.post.url)}`, paste: true },
    { name: 'X', icon: 'brand-x', url: `https://x.com/intent/tweet?text=${encode(short.value)}` },
    { name: 'WhatsApp', icon: 'whatsapp', url: `https://wa.me/?text=${encode(text.value)}` },
]);

async function copy(done = 'Text copied.') {
    try {
        await navigator.clipboard.writeText(text.value);
        message.value = done;
    } catch {
        message.value = 'Your browser did not copy the text. Select it above and copy it yourself.';
    }
}
// A real link opens the site, so no browser blocks it as a popup.
function share(site) {
    if (site.paste) copy(`Text copied. Paste it into your post on ${site.name}.`);
    emit('shared');
}
</script>

<template>
    <div class="space-y-4 text-sm">
        <div>
            <label for="share-text" class="block font-semibold">Your post. Change it as you like.</label>
            <textarea id="share-text" v-model="text" rows="8" class="mt-1 block w-full rounded-md border border-line px-3 py-2"></textarea>
        </div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4" role="group" aria-label="Where to share">
            <a v-for="s in sites" :key="s.name" :href="s.url" target="_blank" rel="noopener noreferrer" class="btn-secondary justify-center px-2" @click="share(s)"><NavIcon :name="s.icon" class="size-4" />{{ s.name }}<span class="sr-only">, opens in a new window</span></a>
        </div>
        <p class="text-ink-muted">LinkedIn and Facebook do not take text from other sites. We copy it for you, and you paste it there.</p>
        <CertificatePicture :certificate="certificate" :text="text" help="Posts with a picture are easier to notice. Paste the text first, then the picture." @shared="emit('shared')" />
        <p role="status" class="font-semibold text-ok break-words">{{ message }}</p>
        <div class="flex flex-wrap gap-3"><button type="button" class="btn-secondary" @click="copy()">Copy text</button><slot /></div>
    </div>
</template>
