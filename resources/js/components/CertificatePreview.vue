<script setup>
// The certificate as it looks now, above its buttons.
import { useCertificatePicture } from '../certificatePicture.js';

const props = defineProps({ certificate: { type: String, required: true } });
const { picture, drawing } = useCertificatePicture(props.certificate);
</script>

<template>
    <div v-if="drawing || picture" class="flex aspect-[1.414] items-center justify-center rounded-md bg-paper-alt p-4 text-sm text-ink-muted">
        <img v-if="picture" :src="picture.src" alt="Your certificate" class="max-h-full max-w-full shadow-card" />
        <template v-else>Preparing a picture…</template>
    </div>
</template>
