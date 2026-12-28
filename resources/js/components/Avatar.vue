<script setup>
import { computed } from 'vue';

// Decoration beside a name that is always written out, so it has no text of its own.
const props = defineProps({ name: { type: String, default: '' }, src: { type: String, default: null }, large: Boolean, square: Boolean });
const initials = computed(() => props.name.split(' ').filter(Boolean).map((n) => [...n][0]).filter((_, i, a) => i === 0 || i === a.length - 1).join('').toUpperCase());
</script>

<template>
    <img v-if="src" :src="src" alt="" loading="lazy" class="shrink-0 border border-line bg-paper" :class="[large ? 'size-20' : 'size-9', square ? 'rounded-md object-contain' : 'rounded-full object-cover']" />
    <span v-else aria-hidden="true" class="flex shrink-0 items-center justify-center bg-brand font-serif text-white" :class="[large ? 'size-20 text-2xl' : 'size-9 text-sm', square ? 'rounded-md' : 'rounded-full']">{{ initials }}</span>
</template>
