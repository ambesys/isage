<script setup>
import { computed, ref, watch } from 'vue';

// Decoration beside a name that is always written out, so it has no text of its own.
const props = defineProps({ name: { type: String, default: '' }, src: { type: String, default: null }, large: Boolean, square: Boolean, size: { type: String, default: null } });
const initials = computed(() => props.name.split(' ').filter(Boolean).map((n) => [...n][0]).filter((_, i, a) => i === 0 || i === a.length - 1).join('').toUpperCase());
const failed = ref(false);
watch(() => props.src, () => { failed.value = false; });
const box = computed(() => ({ xl: 'size-28 sm:size-32', lg: 'size-20', sm: 'size-9' })[props.size ?? (props.large ? 'lg' : 'sm')]);
const text = computed(() => ({ xl: 'text-4xl', lg: 'text-2xl', sm: 'text-sm' })[props.size ?? (props.large ? 'lg' : 'sm')]);
</script>

<template>
    <img v-if="src && !failed" :src="src" alt="" loading="lazy" class="shrink-0 border border-line bg-paper" :class="[box, square ? 'rounded-md object-contain' : 'rounded-full object-cover']" @error="failed = true" />
    <span v-else aria-hidden="true" class="flex shrink-0 items-center justify-center bg-brand font-serif text-white" :class="[box, text, square ? 'rounded-md' : 'rounded-full']">{{ initials }}</span>
</template>
