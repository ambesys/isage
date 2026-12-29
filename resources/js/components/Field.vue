<script setup>
// Labelled form control bound with v-model. Supports text-like inputs, textarea,
// select (options: object or array of {value,label}), checkbox.
import { computed, useId } from 'vue';

const props = defineProps({
    label: { type: String, required: true },
    type: { type: String, default: 'text' },
    error: { type: String, default: null },
    help: { type: String, default: null },
    required: Boolean,
    options: { type: [Object, Array], default: null },
    placeholder: { type: String, default: null },
    maxlength: { type: Number, default: null },
    suggestions: { type: Array, default: null }, // offered while typing; anything else is fine too
    autocomplete: { type: String, default: null },
});
const model = defineModel();
const id = useId();
const opts = computed(() =>
    Array.isArray(props.options)
        ? props.options
        : Object.entries(props.options ?? {}).map(([value, label]) => ({ value, label })),
);
const inputClass = 'block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm';
</script>

<template>
    <div class="space-y-1">
        <label v-if="type === 'checkbox'" :for="id" class="flex items-center gap-2 text-sm">
            <input :id="id" v-model="model" type="checkbox" />
            {{ label }}
        </label>
        <template v-else>
            <label :for="id" class="block text-sm font-medium text-ink">
                {{ label }}<span v-if="required" class="text-bad" aria-hidden="true"> *</span>
            </label>
            <textarea v-if="type === 'textarea'" :id="id" v-model="model" rows="4" :maxlength="maxlength" :class="inputClass" :aria-invalid="!!error" />
            <select v-else-if="type === 'select'" :id="id" v-model="model" :class="inputClass" :aria-invalid="!!error">
                <option :value="null">{{ placeholder ?? 'Select…' }}</option>
                <option v-for="o in opts" :key="o.value" :value="o.value">{{ o.label }}</option>
            </select>
            <input v-else :id="id" v-model="model" :type="type" :placeholder="placeholder" :maxlength="maxlength" :class="inputClass" :aria-invalid="!!error" :autocomplete="autocomplete" :list="suggestions ? `${id}-list` : null" />
            <datalist v-if="suggestions" :id="`${id}-list`"><option v-for="s in suggestions" :key="s" :value="s" /></datalist>
        </template>
        <p v-if="help" class="text-xs text-ink-subtle">{{ help }}</p>
        <p v-if="error" class="text-sm text-bad">{{ error }}</p>
    </div>
</template>
