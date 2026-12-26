<script setup>
// Organization picker: link to an organization on the platform, or type a
// name freely when it is not listed. Value: { ulid: string|null, ror_id: string|null, name: string }.
// A result from ROR has no page here yet; saving the form creates one.
import { ref, watch, useId } from 'vue';

const props = defineProps({ label: String, required: Boolean, mustChoose: Boolean, error: String });
const model = defineModel({ default: () => ({ ulid: null, ror_id: null, name: '' }) });
const id = useId();
const results = ref([]);
const open = ref(false);
let timer;
let selecting = false;

const query = ref(model.value?.name ?? '');
watch(query, (q) => {
    if (selecting) { selecting = false; return; }
    // Typing breaks any previous link until a suggestion is chosen again.
    model.value = { ulid: null, ror_id: null, name: q };
    clearTimeout(timer);
    if (!q || q.length < 2) { results.value = []; return; }
    timer = setTimeout(async () => {
        const res = await fetch(`/app/lookup/organizations?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' } });
        results.value = res.ok ? await res.json() : [];
        open.value = results.value.length > 0;
    }, 250);
});

function choose(org) {
    selecting = true;
    query.value = org.name;
    model.value = { ulid: org.ulid, ror_id: org.ror_id, name: org.name };
    open.value = false;
}

function closeSoon() {
    setTimeout(() => (open.value = false), 150);
}
</script>

<template>
    <div class="relative space-y-1">
        <label :for="id" class="block text-sm font-medium">{{ label }}<span v-if="required" class="text-bad"> *</span></label>
        <input :id="id" v-model="query" type="text" autocomplete="off" role="combobox" :aria-expanded="open"
            class="block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm" @blur="closeSoon" />
        <ul v-if="open" class="absolute z-20 mt-1 w-full rounded-md border border-line bg-paper shadow-[var(--shadow-card)]" role="listbox">
            <li v-for="org in results" :key="org.ulid ?? org.ror_id">
                <button type="button" class="block w-full px-3 py-2 text-left text-sm hover:bg-paper-alt" @mousedown.prevent="choose(org)">
                    {{ org.name }} <span class="text-xs text-ink-subtle">{{ org.location }}</span>
                </button>
            </li>
        </ul>
        <p class="text-xs text-ink-subtle">
            <span v-if="model?.ulid" class="text-ok">Linked to the organization's profile.</span>
            <span v-else-if="model?.ror_id" class="text-ok">Found in ROR, the public registry of research organizations.</span>
            <span v-else-if="mustChoose">Type at least two letters, then choose from the list.</span>
            <span v-else>Choose a suggestion to link the organization, or type the name if it isn't listed.</span>
        </p>
        <p v-if="error" class="text-sm text-bad">{{ error }}</p>
    </div>
</template>
