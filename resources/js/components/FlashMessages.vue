<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const page = usePage();
const messages = computed(() => {
    const flash = page.props.flash ?? {};
    return [
        flash.success && { text: flash.success, cls: 'border-ok text-ok' },
        flash.warning && { text: flash.warning, cls: 'border-warn text-warn' },
        flash.error && { text: flash.error, cls: 'border-bad text-bad' },
    ].filter(Boolean);
});
</script>

<template>
    <div v-for="(m, i) in messages" :key="i" role="status" class="mb-6 rounded-md border-l-4 bg-paper px-4 py-3 text-sm" :class="m.cls">
        {{ m.text }}
    </div>
</template>
