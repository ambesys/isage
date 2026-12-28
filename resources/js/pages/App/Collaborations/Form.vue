<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Field from '../../../components/Field.vue';
import InfoCard from '../../../components/InfoCard.vue';
import SubjectPicker from '../../../components/SubjectPicker.vue';

const props = defineProps({ post: Object, hidden: Boolean, types: Object, modes: Object, countries: Object, maxSubjects: Number, daysOpen: Number });
const base = '/app/network/collaborations';
const p = props.post;
const form = useForm({
    type: p?.type ?? null, title: p?.title ?? '', description: p?.description ?? '', expertise: p?.expertise ?? '', subjects: p?.subjects ?? [],
    mode: p?.mode ?? null, country_code: p?.country_code ?? null, deadline: p?.deadline ?? '', visibility: p?.visibility ?? 'members', adult: false,
}).transform((d) => ({ ...d, subjects: d.subjects.map((s) => s.slug) }));
const submit = () => (p ? form.put(`${base}/${p.id}`) : form.post(base));
const subjectError = () => form.errors.subjects ?? Object.entries(form.errors).find(([k]) => k.startsWith('subjects.'))?.[1];
</script>

<template>
    <AppLayout :title="p ? 'Edit your request' : 'Post a collaboration request'">
        <div v-if="!p && props.hidden" class="form-card space-y-5">
            <p>Others need to see who is asking. Make your profile visible to members first.</p>
            <Link href="/app/profile/basics" class="btn-primary">Your profile</Link>
        </div>
        <form v-else class="form-card space-y-5" @submit.prevent="submit">
            <p v-if="p?.note" class="border-l-2 border-warn pl-4"><strong>Please change this:</strong> <span class="whitespace-pre-line">{{ p.note }}</span></p>
            <Field v-model="form.type" type="select" label="What are you looking for?" :options="props.types" placeholder="Choose one" required :error="form.errors.type" />
            <Field v-model="form.title" label="Title" required :maxlength="150" :error="form.errors.title" help="For example: Co-author for a review of salt marsh restoration" />
            <Field v-model="form.description" type="textarea" label="Description" required :maxlength="3000" :error="form.errors.description" help="What the work is about, what you bring and what you expect. At least 50 characters." />
            <Field v-model="form.expertise" type="textarea" label="Expertise needed" :maxlength="500" :error="form.errors.expertise" />
            <fieldset>
                <legend class="mb-2 text-sm font-semibold">Subjects <span class="font-normal text-ink-subtle">(up to {{ props.maxSubjects }})</span></legend>
                <SubjectPicker v-model="form.subjects" :max="props.maxSubjects" />
                <p v-if="subjectError()" class="mt-1 text-sm text-bad">{{ subjectError() }}</p>
            </fieldset>
            <Field v-model="form.mode" type="select" label="How do you want to work together?" :options="props.modes" placeholder="Choose one" required :error="form.errors.mode" />
            <Field v-model="form.country_code" type="select" label="Preferred country" :options="props.countries" placeholder="Any country" :error="form.errors.country_code" />
            <Field v-model="form.deadline" type="date" label="Deadline" :error="form.errors.deadline" :help="`Without a deadline, the request ends after ${props.daysOpen} days. You can open it again.`" />
            <Field v-model="form.visibility" type="select" label="Who can see it?" :options="[{ value: 'members', label: 'Signed-in members' }, { value: 'public', label: 'Everyone' }]" required :error="form.errors.visibility" />
            <div v-if="!p">
                <Field v-model="form.adult" type="checkbox" label="I am 18 or over" :error="form.errors.adult" />
            </div>
            <p v-if="form.errors.post" class="text-sm text-bad" role="alert">{{ form.errors.post }}</p>
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary" :disabled="form.processing">{{ p ? 'Save' : 'Post request' }}</button>
                <Link :href="base" class="btn-secondary">Cancel</Link>
            </div>
        </form>
        <template #aside>
            <InfoCard title="Who sees your name?"><p>Everyone who sees the request sees your name and headline. If your profile is for members only, so is the request.</p></InfoCard>
            <InfoCard title="Keep it safe"><p>Do not write phone numbers, addresses or unpublished results here. Never ask for money.</p></InfoCard>
            <InfoCard title="Your first request"><p>Our staff check it before it appears. Later ones appear straight away.</p></InfoCard>
        </template>
    </AppLayout>
</template>
