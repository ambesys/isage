<script setup>
import { useForm } from '@inertiajs/vue3';
import SubjectPicker from '../SubjectPicker.vue';
import { useProfileTarget } from '../../profileTarget.js';
import { send, useUnsaved } from '../../unsaved';

const props = defineProps({ subjects: { type: Array, required: true }, suggestedSubjects: { type: Array, default: () => [] }, inSteps: Boolean }); // inSteps: the page has one button for all its forms
const subjectForm = useForm({ subjects: [...props.subjects] });
const target = useProfileTarget();
const save = () => send(target.withReason(subjectForm, (d) => ({ subjects: d.subjects.map((s) => s.slug) })), 'put', `${target.base}/subjects`);
useUnsaved(() => subjectForm.isDirty && !subjectForm.processing, save);
</script>

<template>
    <form class="form-card space-y-4" @submit.prevent="save">
        <h2 id="h-subjects" class="scroll-mt-24 text-xl font-semibold">Subjects</h2>
        <p class="text-sm text-ink-muted">Choose up to 5 from the list. The first one is your main subject.</p>
        <SubjectPicker v-model="subjectForm.subjects" :suggestions="suggestedSubjects" />
        <p v-if="Object.keys(subjectForm.errors).length" class="text-sm text-bad" role="alert">{{ Object.values(subjectForm.errors)[0] }}</p>
        <button v-if="!inSteps" class="btn-primary" :disabled="subjectForm.processing">Save subjects</button>
    </form>
</template>
