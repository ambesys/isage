<script setup>
// Shown in place of an empty list. The drawing is decorative; put the next step in the slot.
defineProps({ art: { type: String, default: 'list' }, text: { type: String, required: true } });
</script>

<template>
    <div class="card flex flex-col items-center gap-3 py-10 text-center">
        <svg viewBox="0 0 96 64" class="h-20 w-auto" aria-hidden="true" focusable="false" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <g v-if="art === 'bell'"><path d="M34 44c4-4 4-9 4-15a10 10 0 0 1 20 0c0 6 0 11 4 15z" stroke="var(--color-brand)" /><path d="M44 50a4 4 0 0 0 8 0M48 19v-4" stroke="var(--color-brand)" /><path d="M24 24c-2 3-2 7 0 10M72 24c2 3 2 7 0 10" stroke="var(--color-line)" /></g>
            <g v-else-if="art === 'check'"><path d="M26 10h30l10 10v34H26z" stroke="var(--color-line)" /><path d="M34 24h16M34 34h12" stroke="var(--color-line)" /><circle cx="64" cy="44" r="12" fill="var(--color-paper)" stroke="var(--color-brand)" stroke-dasharray="4 4" /><path d="M59 44l4 4 7-8" stroke="var(--color-brand)" /></g>
            <g v-else><rect x="22" y="12" width="52" height="16" rx="3" stroke="var(--color-line)" /><path d="M30 20h24" stroke="var(--color-line)" /><rect x="22" y="36" width="52" height="16" rx="3" stroke="var(--color-brand)" stroke-dasharray="4 4" /><path d="M48 40v8M44 44h8" stroke="var(--color-brand)" /></g>
        </svg>
        <p class="text-sm text-ink-muted">{{ text }}</p>
        <slot />
    </div>
</template>
