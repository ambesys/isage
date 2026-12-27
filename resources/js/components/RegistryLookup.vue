<script setup>
// Looks something up in a public registry when the member asks, and offers the
// result for the form. Nothing is filled in until they choose it. The form
// always works without it.
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({ url: String, term: { type: String, default: '' }, button: String, invalid: String, suggest: Boolean });
const emit = defineEmits(['use']);
const state = ref('idle');
const results = ref([]);
const used = ref(null);
let latest = 0;
let timer;

// Choosing a result can fill in the term, so only an unanswered search is cleared.
// With "suggest" it also searches by itself shortly after typing stops.
watch(() => props.term, () => {
    clearTimeout(timer);
    if (props.suggest) used.value = null;
    if (used.value) return;
    latest++; state.value = 'idle'; results.value = [];
    if (props.suggest && props.term.trim().length >= 3) timer = setTimeout(() => look(true), 400);
});
onBeforeUnmount(() => clearTimeout(timer));

async function look(byItself = false) {
    clearTimeout(timer);
    const request = ++latest;
    state.value = 'loading';
    results.value = [];
    used.value = null;
    let answer = { status: 'unavailable', results: [] };
    try {
        const res = await fetch(`${props.url}?q=${encodeURIComponent(props.term)}`, { headers: { Accept: 'application/json' } });
        if (res.ok) answer = await res.json();
        else if (res.status === 429) answer.status = 'busy';
    } catch { /* offline: the message below says what to do */ }
    if (request !== latest) return;
    // Half an ISSN is not a mistake while someone is still typing.
    state.value = byItself && answer.status === 'invalid' ? 'idle' : answer.status;
    results.value = answer.results;
}
// Enter in a search field searches; it must not submit the whole form.
function onEnter(event) {
    if (event.target.tagName !== 'INPUT') return;
    event.preventDefault();
    look();
}
function choose(result) {
    used.value = result.name;
    emit('use', result);
}
</script>

<template>
    <div class="space-y-4 rounded-md bg-paper-alt p-4" @keydown.enter="onEnter">
        <slot />
        <button type="button" class="btn-secondary" :disabled="state === 'loading'" @click="look()">{{ state === 'loading' ? 'Looking…' : button }}</button>
        <div aria-live="polite" class="text-sm">
            <p v-if="used" class="text-ok">Filled in: {{ used }}. Please check the details below.</p>
            <p v-else-if="state === 'invalid'" class="text-bad">{{ invalid }}</p>
            <p v-else-if="state === 'not_found'">Nothing found. You can still fill in the form yourself.</p>
            <p v-else-if="state === 'busy'">That is a lot of searches in a short time. Wait a minute, or fill in the form yourself.</p>
            <p v-else-if="state === 'unavailable'">The registry did not answer. You can still fill in the form yourself.</p>
            <ul v-else-if="results.length" class="divide-y divide-line rounded-md border border-line bg-paper">
                <li v-for="(r, n) in results" :key="n" class="flex flex-wrap items-center justify-between gap-3 p-3">
                    <div class="min-w-0 flex-1 break-words">
                        <p class="font-semibold">{{ r.name }}</p>
                        <p class="text-ink-muted">{{ [r.publisher, r.city, r.country_code, r.lei].filter(Boolean).join(' · ') }}</p>
                        <p v-if="r.issn_print || r.issn_online" class="text-ink-muted">ISSN {{ [r.issn_print && `${r.issn_print} (print)`, r.issn_online && `${r.issn_online} (online)`].filter(Boolean).join(', ') }}</p>
                        <p class="text-xs text-ink-subtle">From {{ r.source }}{{ r.active === false ? ' · no longer active' : '' }}</p>
                    </div>
                    <a v-if="r.page" :href="r.page.url" class="text-brand underline">Already here: see its page</a>
                    <button v-else type="button" class="btn-secondary" @click="choose(r)">Use this<span class="sr-only">: {{ r.name }}</span></button>
                </li>
            </ul>
        </div>
        <p class="text-xs text-ink-subtle"><slot name="note" /></p>
    </div>
</template>
