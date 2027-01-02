<script setup>
// Adds the certificate to "Licenses & certifications" on LinkedIn. LinkedIn may ignore the details, so we list them too.
import { nextTick, ref } from 'vue';
import CertificatePicture from './CertificatePicture.vue';

defineProps({ linkedin: { type: Object, required: true }, certificate: { type: String, required: true } });
const emit = defineEmits(['added']);
const opened = ref(false);
const added = ref(null);
// The link opens LinkedIn in a new window. Here the question changes, and the keyboard moves to its answer.
const open = async () => {
    opened.value = true;
    await nextTick();
    added.value?.focus();
};
</script>

<template>
    <div class="text-sm">
        <p v-if="!opened" class="text-ink-muted">Your certificate appears under "Licenses &amp; certifications" on your LinkedIn profile, with a link where anyone can check it. It takes about a minute.</p>
        <template v-else>
            <p class="text-ink-muted">Save it on LinkedIn, then come back. If LinkedIn's form is empty, copy these details into it:</p>
            <dl class="mt-3 grid gap-x-4 gap-y-1 rounded-md bg-paper-alt p-3 sm:grid-cols-[auto_1fr]">
                <template v-for="(value, label) in linkedin.details" :key="label"><dt class="text-ink-subtle">{{ label }}</dt><dd class="font-semibold break-all">{{ value }}</dd></template>
            </dl>
        </template>
        <div class="mt-4"><CertificatePicture :certificate="certificate" help="Save the picture first. In LinkedIn's form, choose &quot;Add media&quot; and pick it." /></div>
        <div class="mt-5 flex flex-wrap gap-3">
            <a v-if="!opened" :href="linkedin.url" target="_blank" rel="noopener noreferrer" class="btn-primary" autofocus @click="open">Add credential to LinkedIn<span class="sr-only">, opens in a new window</span></a>
            <button v-else ref="added" type="button" class="btn-primary" @click="emit('added')">Yes, it's added</button>
            <slot />
        </div>
    </div>
</template>
