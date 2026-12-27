<script setup>
// Vue counterpart of <x-brand.logo>: uploaded logo, or a monogram placeholder.
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({ dark: { type: Boolean, default: false } }); // on the brand colour
const page = usePage();
const settings = computed(() => page.props.platform.settings);
const darkLogo = computed(() => (props.dark ? page.props.platform.assets?.logo_dark : null) ?? null);
const logo = computed(() => darkLogo.value ?? page.props.platform.assets?.logo_light ?? null);
const initials = computed(() =>
    String(settings.value.brand?.short_name ?? '')
        .replace(/[^\p{L}\p{N}]/gu, '')
        .slice(0, 2)
        .toUpperCase(),
);
</script>

<template>
    <img v-if="logo" :src="logo" :alt="settings.brand.name" class="h-9 w-auto" :class="{ 'rounded bg-paper p-1': props.dark && !darkLogo }" />
    <span v-else class="inline-flex items-center gap-2">
        <span
            aria-hidden="true"
            class="inline-flex h-9 w-9 items-center justify-center rounded-md font-serif text-sm font-bold"
            :class="props.dark ? 'bg-paper-alt text-brand' : 'bg-brand text-white'"
            >{{ initials }}</span
        >
        <span class="font-serif text-lg font-semibold" :class="props.dark ? 'text-white' : 'text-ink'">{{ settings.brand.name }}</span>
    </span>
</template>
