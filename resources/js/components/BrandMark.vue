<script setup>
// Vue counterpart of <x-brand.logo>: the symbol, with the platform name beside it as normal text.
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({ dark: { type: Boolean, default: false } }); // on the brand colour
const page = usePage();
const assets = computed(() => page.props.platform.assets ?? {});
const darkLogo = computed(() => (props.dark ? assets.value.logo_dark : null) ?? null);
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <img :src="darkLogo ?? assets.logo_light" alt="" class="h-9 w-auto sm:h-11 max-w-40" :class="{ 'rounded bg-paper p-1': props.dark && !darkLogo }" />
        <span class="font-serif text-2xl sm:text-3xl font-semibold leading-none" :class="props.dark ? 'text-white' : 'text-ink'">{{ page.props.platform.settings.brand.name }}</span>
    </span>
</template>
