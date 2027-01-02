<script setup>
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Field from '../Field.vue';
import { useProfileTarget } from '../../profileTarget.js';
import { send, useUnsaved } from '../../unsaved';

const props = defineProps({ profile: { type: Object, required: true }, countries: { type: Object, required: true }, languages: { type: Object, required: true }, titles: { type: Array, required: true }, suggestedCountry: { type: String, default: null }, inSteps: Boolean }); // inSteps: the page has one button for all its forms
const { title, headline, bio, country_code, city, primary_language } = props.profile;
const basics = useForm({ title, headline, bio, country_code, city, primary_language });
if (props.suggestedCountry) basics.country_code = props.suggestedCountry;
const target = useProfileTarget();
const save = () => send(target.withReason(basics), 'put', `${target.base}/basics`);
useUnsaved(() => basics.isDirty && !basics.processing, save);

const cities = ref([]);
let timer;
watch(() => [basics.city, basics.country_code], ([q, country]) => {
    clearTimeout(timer);
    if (!country || (q ?? '').trim().length < 2) { cities.value = []; return; }
    timer = setTimeout(async () => {
        const res = await fetch(`/app/profile/cities?${new URLSearchParams({ q, country })}`, { headers: { Accept: 'application/json' } });
        if (res.ok && q === basics.city) cities.value = await res.json();
    }, 250);
});
</script>

<template>
    <form class="form-card space-y-5" @submit.prevent="save">
        <h2 id="h-basics" class="scroll-mt-24 text-xl font-semibold">Basic information</h2>
        <Field v-model="basics.title" type="select" label="Title (optional)" :options="Object.fromEntries(titles.map((t) => [t, t]))" :error="basics.errors.title" help="Shown before your name on your profile and in lists. Your certificate and card show it once we have checked your doctorate or your position as a professor. Ask for the check under Verification." />
        <Field v-model="basics.headline" label="Professional headline" :maxlength="220" placeholder="e.g. Associate Professor of Chemistry researching catalysis" :error="basics.errors.headline" />
        <Field v-model="basics.bio" type="textarea" label="About" :maxlength="5000" :error="basics.errors.bio" />
        <div class="grid gap-5 sm:grid-cols-2">
            <Field v-model="basics.country_code" type="select" label="Country" :options="countries" :error="basics.errors.country_code" :help="suggestedCountry && basics.country_code === suggestedCountry ? 'Suggested from your connection. Change it if it is wrong.' : null" />
            <Field v-model="basics.city" label="City" :maxlength="100" :suggestions="cities" :error="basics.errors.city" />
        </div>
        <p class="text-sm text-ink-muted">Only your city and country can appear on your profile. We do not ask for your street address.</p>
        <Field v-model="basics.primary_language" type="select" label="Primary language" :options="languages" :error="basics.errors.primary_language" />
        <button v-if="!inSteps" class="btn-primary" :disabled="basics.processing">Save</button>
    </form>
</template>
