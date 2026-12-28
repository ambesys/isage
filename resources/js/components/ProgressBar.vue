<script setup>
defineProps({ value: { type: Number, required: true }, label: { type: String, required: true } });
</script>

<template>
    <div class="h-2 overflow-hidden rounded-full bg-line" role="progressbar" :aria-label="label" :aria-valuenow="value" aria-valuemin="0" aria-valuemax="100"><div class="progress-fill h-full rounded-full bg-secondary" :style="{ width: `${value}%` }"></div></div>
</template>
