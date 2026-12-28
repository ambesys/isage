<script setup>
// Same as resources/views/components/layout/breadcrumbs.blade.php. The last entry is this page.
import { Link } from '@inertiajs/vue3';

defineProps({ trail: { type: Array, required: true } });
</script>

<template>
    <nav aria-label="Breadcrumb" class="mb-2 break-words text-sm text-ink-subtle">
        <template v-for="(step, n) in trail" :key="n"><span v-if="n === trail.length - 1" aria-current="page">{{ step.label }}</span><template v-else><Link :href="step.href" class="underline">{{ step.label }}</Link> / </template></template>
    </nav>
</template>
