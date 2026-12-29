<script setup>
// The list on the left of a page with many parts. The current entry shows its own parts below it.
import { Link } from '@inertiajs/vue3';

// entries: { label, href, done?: boolean, waiting?: number, full?: true (see TabRow), items?: [{ label, href, count? }] }
defineProps({ label: { type: String, required: true }, entries: { type: Array, required: true }, current: { type: String, required: true }, numbered: Boolean });
</script>

<template>
    <nav :aria-label="label" class="card p-3">
        <component :is="numbered ? 'ol' : 'ul'" class="space-y-1 text-sm">
            <li v-for="(e, i) in entries" :key="e.href">
                <component :is="e.full ? 'a' : Link" :href="e.href" class="flex items-center gap-3 rounded-md px-3 py-2 font-medium" :class="e.label === current ? 'bg-paper-alt text-brand' : 'text-ink-muted hover:bg-paper-alt hover:text-brand'" :aria-current="e.label === current ? (numbered ? 'step' : 'page') : undefined">
                    <span v-if="numbered" class="grid size-6 shrink-0 place-items-center rounded-full border text-xs" :class="e.done ? 'border-ok bg-ok text-white' : 'border-line bg-paper'" aria-hidden="true">{{ e.done ? '✓' : i + 1 }}</span>
                    {{ e.label }}<span v-if="e.done" class="sr-only"> (done)</span>
                    <span v-if="e.waiting" class="ml-auto min-w-5 rounded-full bg-brand px-1.5 text-center text-xs leading-5 text-white">{{ e.waiting }}<span class="sr-only"> waiting for you</span></span>
                </component>
                <ul v-if="e.label === current && e.items?.length" class="mt-1 mb-2 ml-3 border-l border-line">
                    <li v-for="p in e.items" :key="p.href"><a :href="p.href" class="flex justify-between gap-3 py-1.5 pr-3 pl-4 text-ink-muted hover:text-brand hover:underline">{{ p.label }}<span v-if="p.count !== null" class="text-ink-subtle">{{ p.count }}<span class="sr-only"> entries</span></span></a></li>
                </ul>
            </li>
        </component>
    </nav>
</template>
