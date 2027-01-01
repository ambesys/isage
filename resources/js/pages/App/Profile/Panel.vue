<script setup>
// The form of one part of the profile, in a popup over the profile page.
import { computed } from 'vue';
import InfoCard from '../../../components/InfoCard.vue';
import PopupFrame from '../../../components/PopupFrame.vue';
import SectionEditor from '../../../components/SectionEditor.vue';
import AboutForm from '../../../components/profile/AboutForm.vue';
import InterestsForm from '../../../components/profile/InterestsForm.vue';
import NameForm from '../../../components/profile/NameForm.vue';
import PhotoForm from '../../../components/profile/PhotoForm.vue';
import RolesForm from '../../../components/profile/RolesForm.vue';
import SubjectsForm from '../../../components/profile/SubjectsForm.vue';
import UsernameForm from '../../../components/profile/UsernameForm.vue';

const props = defineProps({
    part: { type: String, required: true }, section: Object, countries: Object, profile: Object, name: Object, roles: Object, organization: Object, orcid: Object,
    interests: Array, subjects: Array, suggestedSubjects: Array, languages: Object, titles: Array, suggestedCountry: String,
});
// From "I work or study here": the organization is already chosen.
const { ulid = null, ror_id = null, name: organizationName = '' } = props.organization ?? {};
const preset = organizationName ? { organization: { ulid, ror_id, name: organizationName }, is_current: true } : {};

const form = computed(() => ({
    photo: [PhotoForm, { profile: props.profile }],
    name: [NameForm, { profile: props.profile, name: props.name }],
    about: [AboutForm, { profile: props.profile, countries: props.countries, languages: props.languages, titles: props.titles, suggestedCountry: props.suggestedCountry }],
    username: [UsernameForm, { profile: props.profile }],
    roles: [RolesForm, { roles: props.roles }],
    subjects: [SubjectsForm, { subjects: props.subjects, suggestedSubjects: props.suggestedSubjects }],
    interests: [InterestsForm, { interests: props.interests }],
})[props.part] ?? [SectionEditor, { section: props.section, countries: props.countries, preset }]);
</script>

<template>
    <PopupFrame title="Edit profile">
        <component :is="form[0]" v-bind="form[1]" />
        <InfoCard v-if="part === 'affiliations'" title="No request needed" class="mt-5"><p>Choose the place where you work or study and save. Nobody has to approve it, and it does not make you its representative.</p></InfoCard>
        <InfoCard v-else-if="orcid?.connected" title="ORCID is connected" class="mt-5">
            <p>You signed in at ORCID and proved that <span class="font-mono">{{ orcid.connected }}</span> is yours. If you change it in the list, the proof ends.</p>
            <p><a href="/app/settings/account#sign-in-h" class="text-brand underline">Manage it under Settings → Account</a></p>
        </InfoCard>
        <InfoCard v-else-if="orcid?.available" title="Connect your ORCID iD" class="mt-5">
            <p>Sign in at ORCID to prove that an iD is yours. It replaces an iD that you typed. We keep only the iD. We cannot read or change your ORCID record.</p>
            <p><a href="/app/settings/account#sign-in-h" class="btn-secondary">Connect ORCID under Account</a></p>
        </InfoCard>
    </PopupFrame>
</template>
