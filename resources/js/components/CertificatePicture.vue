<script setup>
// The member's certificate as a picture, to copy, save or (on phones) share into a post or a LinkedIn credential.
import { computed, ref } from 'vue';
import { useCertificatePicture } from '../certificatePicture.js';

const props = defineProps({ certificate: { type: String, required: true }, help: { type: String, required: true }, text: { type: String, default: null } }); // text: for the share menu of a phone
const emit = defineEmits(['shared']);
const { picture, drawing } = useCertificatePicture(props.certificate);
const message = ref('');
const file = () => new File([picture.value.blob], picture.value.name, { type: 'image/png' });
const canShare = computed(() => Boolean(props.text && picture.value && navigator.canShare && matchMedia('(pointer: coarse)').matches && navigator.canShare({ files: [file()] })));
async function share() {
    try {
        await navigator.share({ text: props.text, files: [file()] });
        emit('shared');
    } catch (e) {
        if (e.name !== 'AbortError') message.value = 'Sharing did not work. Save the picture instead.';
    }
}
async function copy() {
    try {
        await navigator.clipboard.write([new ClipboardItem({ 'image/png': picture.value.blob })]);
        message.value = 'Picture copied.';
    } catch {
        message.value = 'Your browser did not copy the picture. Save it instead.';
    }
}
</script>

<template>
    <p v-if="drawing" class="text-ink-muted">Preparing a picture of your certificate…</p>
    <div v-else-if="picture" class="flex flex-wrap items-start gap-4 border-t border-line pt-4">
        <img :src="picture.src" alt="Your certificate" class="w-40 rounded border border-line" />
        <div class="min-w-0 flex-1 basis-48">
            <p class="font-semibold">Add a picture of your certificate</p>
            <p class="mt-1 text-ink-muted">{{ help }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <button v-if="canShare" type="button" class="btn-secondary" @click="share">Share picture and text</button>
                <button type="button" class="btn-secondary" @click="copy">Copy picture</button>
                <a :href="picture.src" :download="picture.name" class="btn-secondary">Save picture</a>
            </div>
            <p role="status" class="font-semibold text-ok" :class="{ 'mt-2': message }">{{ message }}</p>
        </div>
    </div>
</template>
