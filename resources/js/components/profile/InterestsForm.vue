<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useProfileTarget } from '../../profileTarget.js';
import { send, useUnsaved } from '../../unsaved';

const props = defineProps({ interests: { type: Array, required: true }, inSteps: Boolean }); // inSteps: the page has one button for all its forms
const interestForm = useForm({ interests: [...props.interests] });
const newInterest = ref('');
function addInterest() {
    const v = newInterest.value.trim();
    if (v && !interestForm.interests.includes(v) && interestForm.interests.length < 15) interestForm.interests.push(v);
    newInterest.value = '';
}
const target = useProfileTarget();
const save = () => { addInterest(); return send(target.withReason(interestForm), 'put', `${target.base}/interests`); };
useUnsaved(() => (interestForm.isDirty || newInterest.value.trim() !== '') && !interestForm.processing, save);
</script>

<template>
    <form class="form-card" @submit.prevent="save">
        <h2 id="h-interests" class="scroll-mt-24 text-xl font-semibold">Research interests</h2>
        <p class="mt-2 text-sm text-ink-muted">Your own words, for anything more specific than a subject.</p>
        <ul class="mt-3 flex flex-wrap gap-2">
            <li v-for="(t, i) in interestForm.interests" :key="t" class="flex items-center gap-1 rounded-full bg-paper-alt px-3 py-1 text-sm">
                {{ t }} <button type="button" :aria-label="`Remove ${t}`" class="text-ink-subtle" @click="interestForm.interests.splice(i, 1)">×</button>
            </li>
        </ul>
        <div class="mt-3 flex gap-2">
            <input v-model="newInterest" type="text" maxlength="80" placeholder="Add an interest and press Enter" aria-label="New research interest"
                class="w-full rounded-md border border-line px-3 py-2 text-sm" @keydown.enter.prevent="addInterest" />
            <button type="button" class="btn-secondary" @click="addInterest">Add</button>
        </div>
        <p v-if="Object.keys(interestForm.errors).length" class="mt-2 text-sm text-bad">{{ Object.values(interestForm.errors)[0] }}</p>
        <button v-if="!inSteps" class="btn-primary mt-4" :disabled="interestForm.processing">Save interests</button>
    </form>
</template>
