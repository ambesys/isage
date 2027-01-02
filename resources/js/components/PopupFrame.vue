<script setup>
// A page shown in a frame over the member's own profile page (resources/js/profileEdit.js opens it).
// After a save the profile page closes the frame and shows the new version, unless another form in it has unsaved changes.
import { onBeforeUnmount, onMounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import FlashMessages from './FlashMessages.vue';
import NavIcon from './NavIcon.vue';
import { ask } from '../ask.js';
import { hasUnsaved } from '../unsaved';

defineProps({ title: { type: String, required: true } });
const tell = (message) => window.parent.postMessage({ profileEdit: message }, window.location.origin);
let saving = false;
let saved = false;
async function close() {
    if (!hasUnsaved() || (await ask('Close without saving?\nYour changes are lost.', 'Close', { danger: true, no: 'Go back' }))) tell(saved ? 'saved' : 'close');
}
defineExpose({ close });
const onKey = (e) => { if (e.key === 'Escape' && !document.querySelector('dialog[open]')) close(); };

const stops = [];
onMounted(() => {
    // Links to other pages open in the whole window.
    document.head.append(Object.assign(document.createElement('base'), { target: '_top' }));
    stops.push(
        router.on('before', ({ detail: { visit } }) => {
            if (visit.method !== 'get' || visit.url.pathname === window.location.pathname) return true;
            window.top.location.href = visit.url.href;
            return false;
        }),
        router.on('start', ({ detail: { visit } }) => { saving = visit.method !== 'get'; }),
        router.on('success', () => {
            if (!saving) return;
            saved = true;
            if (!hasUnsaved()) tell('saved');
        }),
    );
    window.addEventListener('keydown', onKey);
    tell('ready');
});
onBeforeUnmount(() => { stops.forEach((stop) => stop()); window.removeEventListener('keydown', onKey); });
</script>

<template>
    <Head :title="title" />
    <main id="main" class="min-h-screen bg-paper-alt p-4 sm:p-6">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold">{{ title }}</h1>
            <button type="button" class="-mr-2 flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted hover:bg-paper hover:text-brand" @click="close"><NavIcon name="x" class="size-5" /><span class="sr-only">Close</span></button>
        </div>
        <FlashMessages />
        <slot />
    </main>
</template>
