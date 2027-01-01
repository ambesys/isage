<script setup>
// Our own popup for a small task, with the look of ask.js. The parent calls open() and close().
// What is inside is built when it opens.
import { nextTick, ref, useId } from 'vue';
import NavIcon from './NavIcon.vue';

defineProps({ title: { type: String, required: true }, icon: { type: String, default: null }, wide: Boolean });
const emit = defineEmits(['close']);
const dialog = ref(null);
const shown = ref(false);
const id = useId();
// The content comes first, so that the keyboard starts at its main button.
const open = async () => { shown.value = true; await nextTick(); dialog.value.showModal(); };
const close = () => dialog.value.close();
defineExpose({ open, close });
</script>

<template>
    <dialog ref="dialog" class="popup" :class="{ 'max-w-xl!': wide }" :aria-labelledby="id" @close="shown = false; emit('close')">
        <div class="flex items-start gap-3">
            <span v-if="icon" class="flex size-10 shrink-0 items-center justify-center rounded-full bg-brand text-white"><NavIcon :name="icon" class="size-5" /></span>
            <h2 :id="id" class="min-w-0 flex-1 self-center text-xl font-semibold">{{ title }}</h2>
            <button type="button" class="-mt-1 -mr-2 flex size-11 shrink-0 items-center justify-center rounded-full text-ink-muted hover:bg-sage-tint hover:text-brand" @click="close"><NavIcon name="x" class="size-5" /><span class="sr-only">Close</span></button>
        </div>
        <div v-if="shown" class="mt-3"><slot /></div>
    </dialog>
</template>
