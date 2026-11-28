<script setup>
// Vue counterpart of <x-brand.logo>: uploaded logo, or a monogram placeholder.
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const settings = computed(() => page.props.platform.settings);
const logo = computed(() => page.props.platform.assets?.logo_light ?? null);
const initials = computed(() =>
    String(settings.value.brand?.short_name ?? '')
        .replace(/[^\p{L}\p{N}]/gu, '')
        .slice(0, 2)
        .toUpperCase(),
);
</script>

<template>
    <img v-if="logo" :src="logo" :alt="settings.brand.name" class="h-9 w-auto" />
    <span v-else class="inline-flex items-center gap-2">
        <span
            aria-hidden="true"
            class="inline-flex h-9 w-9 items-center justify-center rounded-md bg-brand font-serif text-sm font-bold text-white"
            >{{ initials }}</span
        >
        <span class="font-serif text-lg font-semibold text-ink">{{ settings.brand.name }}</span>
    </span>
</template>
