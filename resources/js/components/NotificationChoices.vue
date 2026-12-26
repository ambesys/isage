<script setup>
// One table of e-mail and in-app switches. `choices` is the form's { type: { mail, in_app } }.
defineProps({ items: { type: Array, required: true } });
const choices = defineModel({ type: Object, required: true });
</script>

<template>
    <table class="mt-2 w-full text-sm">
        <thead class="text-left text-ink-subtle"><tr><th class="py-2">Event</th><th class="w-20 text-center">E-mail</th><th class="w-20 text-center">In app</th></tr></thead>
        <tbody class="divide-y divide-line">
            <tr v-for="p in items" :key="p.type">
                <td class="py-2">{{ p.label }}<span v-if="p.required" class="ml-1 text-xs text-ink-subtle">(always on)</span></td>
                <td class="text-center"><input v-model="choices[p.type].mail" type="checkbox" :disabled="p.required" :aria-label="`E-mail: ${p.label}`" /></td>
                <td class="text-center"><input v-model="choices[p.type].in_app" type="checkbox" :disabled="p.required" :aria-label="`In app: ${p.label}`" /></td>
            </tr>
        </tbody>
    </table>
</template>
