<script setup>
// A column heading that sorts the list. The first click uses the column's usual direction, the next one turns it around.
import { computed } from 'vue';

const props = defineProps({ column: { type: String, required: true }, sort: { type: Object, required: true }, first: { type: String, default: 'asc' } });
const emit = defineEmits(['sort']);
const active = computed(() => props.sort.by === props.column);
const next = computed(() => (active.value ? (props.sort.dir === 'asc' ? 'desc' : 'asc') : props.first));
</script>

<template>
    <th :aria-sort="active ? (sort.dir === 'asc' ? 'ascending' : 'descending') : 'none'">
        <button type="button" class="-mx-1 inline-flex items-center gap-1 rounded px-1 py-2 whitespace-nowrap hover:text-brand" :class="active && 'font-semibold text-brand'" @click="emit('sort', { by: column, dir: next })">
            <slot /><span aria-hidden="true" class="w-3 text-xs" :class="!active && 'opacity-40'">{{ active ? (sort.dir === 'asc' ? '↑' : '↓') : '↕' }}</span>
        </button>
    </th>
</template>
