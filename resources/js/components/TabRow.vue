<script setup>
// Tabs that are pages of their own. On phones the row scrolls sideways and keeps the current tab in sight.
import { nextTick, onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';

// tabs: { label, href, waiting?: number, full?: true when the address may answer with a page outside the member area }
const props = defineProps({ label: { type: String, required: true }, tabs: { type: Array, required: true }, current: { type: String, required: true } });
const bar = ref(null);
onMounted(async () => {
    await nextTick();
    const current = bar.value?.querySelector('[aria-current]');
    if (current) bar.value.scrollLeft = current.offsetLeft - (bar.value.clientWidth - current.offsetWidth) / 2;
});
</script>

<template>
    <nav :aria-label="props.label" class="mb-6 border-b border-line">
        <ul ref="bar" class="tab-row relative flex gap-1 overflow-x-auto text-sm font-medium">
            <li v-for="t in props.tabs" :key="t.href" class="shrink-0">
                <component :is="t.full ? 'a' : Link" :href="t.href" class="flex items-center gap-2 border-b-2 px-3 py-3" :class="t.label === props.current ? 'border-brand text-brand' : 'border-transparent text-ink-muted hover:text-brand'" :aria-current="t.label === props.current ? 'page' : undefined">
                    {{ t.label }}<span v-if="t.waiting" class="min-w-5 rounded-full bg-brand px-1.5 text-center text-xs leading-5 text-white">{{ t.waiting }}<span class="sr-only"> waiting for you</span></span>
                </component>
            </li>
        </ul>
    </nav>
</template>
