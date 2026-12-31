<script setup>
// One form, in a frame over the member's own profile page (resources/js/profileEdit.js opens it).
// After a save the profile page closes the frame and shows the new version.
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import FlashMessages from '../../../components/FlashMessages.vue';
import SectionEditor from '../../../components/SectionEditor.vue';
import AboutForm from '../../../components/profile/AboutForm.vue';
import InterestsForm from '../../../components/profile/InterestsForm.vue';
import NameForm from '../../../components/profile/NameForm.vue';
import PhotoForm from '../../../components/profile/PhotoForm.vue';
import RolesForm from '../../../components/profile/RolesForm.vue';
import SubjectsForm from '../../../components/profile/SubjectsForm.vue';
import { ask } from '../../../ask.js';
import { hasUnsaved } from '../../../unsaved';

const props = defineProps({
    part: { type: String, required: true }, section: Object, countries: Object, profile: Object, name: Object, roles: Object,
    interests: Array, subjects: Array, suggestedSubjects: Array, languages: Object, titles: Array, suggestedCountry: String, contact: Object,
});

const form = computed(() => ({
    photo: [PhotoForm, { profile: props.profile }],
    name: [NameForm, { profile: props.profile, name: props.name }],
    about: [AboutForm, { profile: props.profile, countries: props.countries, languages: props.languages, titles: props.titles, suggestedCountry: props.suggestedCountry }],
    roles: [RolesForm, { roles: props.roles }],
    subjects: [SubjectsForm, { subjects: props.subjects, suggestedSubjects: props.suggestedSubjects }],
    interests: [InterestsForm, { interests: props.interests }],
})[props.part] ?? [SectionEditor, { section: props.section, countries: props.countries }]);

const tell = (message) => window.parent.postMessage({ profileEdit: message }, window.location.origin);
async function close() {
    if (!hasUnsaved() || (await ask('Close without saving?\nYour changes are lost.', 'Close', { danger: true, no: 'Go back' }))) tell('close');
}
const onKey = (e) => { if (e.key === 'Escape' && !document.querySelector('dialog[open]')) close(); };

let saving = false;
const stops = [];
onMounted(() => {
    // Links to other pages open in the whole window.
    document.head.append(Object.assign(document.createElement('base'), { target: '_top' }));
    stops.push(
        router.on('before', ({ detail: { visit } }) => {
            if (visit.method !== 'get' || visit.url.pathname === window.location.pathname) return true;
            window.top.location.href = visit.url.href;
            return false;
        }),
        router.on('start', ({ detail: { visit } }) => { saving = visit.method !== 'get'; }),
        router.on('success', () => { if (saving) tell('saved'); }),
    );
    window.addEventListener('keydown', onKey);
    tell('ready');
});
onBeforeUnmount(() => { stops.forEach((stop) => stop()); window.removeEventListener('keydown', onKey); });
</script>

<template>
    <Head title="Edit profile" />
    <main id="main" class="min-h-screen bg-paper-alt p-4 sm:p-6">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h1 class="text-xl font-semibold">Edit profile</h1>
            <button type="button" class="btn-secondary" @click="close">Close</button>
        </div>
        <FlashMessages />
        <component :is="form[0]" v-bind="form[1]" />
    </main>
</template>
