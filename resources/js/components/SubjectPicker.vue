<script setup>
// Subjects from the shared list, in order. The first is the main one.
import { computed, ref, watch } from 'vue';

const props = defineProps({ max: { type: Number, default: 5 }, suggestions: { type: Array, default: () => [] } });
const chosen = defineModel({ default: () => [] });
const query = ref('');
const results = ref([]);
const searched = ref(false);
let timer;
let latest = 0;

const has = (s) => chosen.value.some((c) => c.slug === s.slug);
const full = computed(() => chosen.value.length >= props.max);
const offers = computed(() => props.suggestions.filter((s) => !has(s)));

watch(query, (q) => {
    clearTimeout(timer);
    searched.value = false;
    const run = ++latest;
    if (q.trim().length < 2) { results.value = []; return; }
    timer = setTimeout(async () => {
        const res = await fetch(`/app/profile/subjects/search?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
        const found = res.ok ? await res.json() : [];
        if (run !== latest) return;
        results.value = found;
        searched.value = true;
    }, 250);
});
function add(s) {
    if (full.value || has(s)) return;
    chosen.value = [...chosen.value, s];
    query.value = '';
}
const remove = (i) => (chosen.value = chosen.value.filter((_, n) => n !== i));
const first = (i) => (chosen.value = [chosen.value[i], ...chosen.value.filter((_, n) => n !== i)]);
</script>

<template>
    <div class="space-y-4">
        <ol v-if="chosen.length" class="divide-y divide-line rounded-md border border-line text-sm">
            <li v-for="(s, i) in chosen" :key="s.slug" class="flex items-start justify-between gap-3 p-3">
                <span class="min-w-0 break-words"><span class="font-semibold">{{ s.name }}</span><span v-if="i === 0" class="ml-2 text-xs text-ink-subtle">Main subject</span><br /><span class="text-xs text-ink-subtle">{{ s.path }}</span></span>
                <span class="flex shrink-0 gap-3">
                    <button v-if="i > 0" type="button" class="text-brand underline" @click="first(i)">Make main<span class="sr-only"> subject: {{ s.name }}</span></button>
                    <button type="button" class="text-bad underline" @click="remove(i)">Remove<span class="sr-only"> {{ s.name }}</span></button>
                </span>
            </li>
        </ol>
        <p v-if="full" class="text-sm text-ink-muted">You have chosen {{ max }} subjects. Remove one to add another.</p>
        <template v-else>
            <div>
                <label for="subject-search" class="block text-sm font-medium">Search for a subject</label>
                <input id="subject-search" v-model="query" type="search" autocomplete="off" maxlength="100" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm" @keydown.enter.prevent />
            </div>
            <ul v-if="results.length" class="max-h-72 divide-y divide-line overflow-y-auto rounded-md border border-line text-sm" aria-label="Search results">
                <li v-for="s in results" :key="s.slug"><button type="button" class="block w-full px-3 py-2 text-left hover:bg-paper-alt disabled:opacity-50" :disabled="has(s)" @click="add(s)">{{ s.name }}<br /><span class="text-xs text-ink-subtle">{{ s.path || 'Broad subject' }}</span></button></li>
            </ul>
            <p v-else-if="searched" class="text-sm text-ink-muted" role="status">No subject matches. Try a broader word.</p>
            <div v-if="offers.length && !query" class="text-sm">
                <p class="text-ink-muted">Your publications are mostly about:</p>
                <ul class="mt-2 flex flex-wrap gap-2"><li v-for="s in offers" :key="s.slug"><button type="button" class="rounded-full border border-line px-3 py-1 hover:bg-paper-alt" @click="add(s)">+ {{ s.name }}</button></li></ul>
            </div>
        </template>
    </div>
</template>
