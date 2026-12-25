<script setup>
defineProps({ title: { type: String, required: true } });
</script>

<template>
    <section class="card">
        <h2 class="eyebrow">{{ title }}</h2>
        <div class="mt-2 space-y-2 text-sm text-ink-muted"><slot /></div>
    </section>
</template>
