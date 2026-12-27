<script setup>
// A link to a list, or only its text while staff keep that list closed.
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({ to: { type: String, required: true } });
const page = usePage();
const open = computed(() => !(page.props.closedDirectories ?? []).includes(props.to.slice(1)));
</script>

<template>
    <a v-if="open" :href="to" class="text-brand underline"><slot /></a>
    <span v-else><slot /></span>
</template>
