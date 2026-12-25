<script setup>
import { Link } from '@inertiajs/vue3';
defineProps({ links: { type: Array, required: true } });
</script>

<template>
    <nav v-if="links.length > 3" aria-label="Pagination" class="mt-6 flex flex-wrap gap-1">
        <template v-for="(link, i) in links" :key="i">
            <Link v-if="link.url" :href="link.url" preserve-scroll class="rounded border border-line px-3 py-1 text-sm"
                :class="link.active ? 'bg-brand text-white' : 'bg-paper hover:bg-paper-alt'"><span v-html="link.label" /></Link>
            <span v-else class="rounded border border-line px-3 py-1 text-sm text-ink-subtle" v-html="link.label" />
        </template>
    </nav>
</template>
