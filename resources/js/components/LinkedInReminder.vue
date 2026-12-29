<script setup>
// Suggests adding the membership to LinkedIn. When it shows is decided on the server (Services/LinkedInReminder).
import { nextTick, onMounted, ref } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import NavIcon from './NavIcon.vue';

defineProps({ linkedin: { type: Object, required: true } });
const popup = ref(null);
const added = ref(null);
const opened = ref(false);
const http = useHttp({ answer: 'shown' });
const tell = (answer) => {
    http.answer = answer;
    // If this fails, the popup simply comes back another time.
    http.post('/app/membership/linkedin').catch(() => {});
};
const end = () => {
    tell('end');
    popup.value.close();
};
// The link opens LinkedIn in a new window. Here the question changes, and the keyboard moves to its answer.
const open = async () => {
    opened.value = true;
    await nextTick();
    added.value?.focus();
};
onMounted(() => {
    popup.value.showModal();
    tell('shown');
});
</script>

<template>
    <dialog ref="popup" class="popup" aria-labelledby="linkedin-h" aria-describedby="linkedin-p">
        <span class="flex size-12 items-center justify-center rounded-full bg-brand text-white"><NavIcon name="linkedin" class="size-6" /></span>
        <h2 id="linkedin-h" class="mt-4 text-xl font-semibold">{{ opened ? 'Did you add it?' : 'Add your membership to LinkedIn' }}</h2>
        <template v-if="!opened">
            <p id="linkedin-p" class="mt-2 text-sm text-ink-muted">Show it under "Licenses &amp; certifications" on your LinkedIn profile, with a link where anyone can check it. It takes about a minute.</p>
        </template>
        <template v-else>
            <p id="linkedin-p" class="mt-2 text-sm text-ink-muted">If LinkedIn's form is empty, copy these details into it:</p>
            <dl class="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[auto_1fr]">
                <template v-for="(value, label) in linkedin.details" :key="label"><dt class="text-ink-subtle">{{ label }}</dt><dd class="font-semibold break-all">{{ value }}</dd></template>
            </dl>
        </template>
        <div class="mt-6 flex flex-wrap gap-3">
            <a v-if="!opened" :href="linkedin.url" target="_blank" rel="noopener noreferrer" class="btn-primary" autofocus @click="open">Add to LinkedIn<span class="sr-only">, opens in a new window</span></a>
            <button v-else ref="added" type="button" class="btn-primary" @click="end">Yes, it's added</button>
            <button type="button" class="btn-secondary" @click="popup.close()">{{ opened ? 'Not yet' : 'Not now' }}</button>
        </div>
        <button v-if="!opened" type="button" class="mt-4 min-h-11 text-sm text-brand underline" @click="end">I already added it, or don't ask again</button>
    </dialog>
</template>
