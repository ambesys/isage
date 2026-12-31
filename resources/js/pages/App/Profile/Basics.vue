<script setup>
import ProfileEditor from '../../../components/ProfileEditor.vue';
import SectionEditor from '../../../components/SectionEditor.vue';
import AboutForm from '../../../components/profile/AboutForm.vue';
import ImportCard from '../../../components/profile/ImportCard.vue';
import InterestsForm from '../../../components/profile/InterestsForm.vue';
import NameForm from '../../../components/profile/NameForm.vue';
import PhotoForm from '../../../components/profile/PhotoForm.vue';
import RolesForm from '../../../components/profile/RolesForm.vue';
import SubjectsForm from '../../../components/profile/SubjectsForm.vue';
import UsernameForm from '../../../components/profile/UsernameForm.vue';

defineProps({
    profile: Object, name: Object, roles: Object, interests: Array, subjects: Array, suggestedSubjects: Array, contact: Object,
    countries: Object, languages: Object, titles: Array, suggestedCountry: String,
});
</script>

<template>
    <ProfileEditor tab="Basics">
        <div class="space-y-6">
            <ImportCard />
            <PhotoForm :profile="profile" />
            <NameForm :profile="profile" :name="name" />
            <AboutForm :profile="profile" :countries="countries" :languages="languages" :titles="titles" :suggested-country="suggestedCountry" />
            <UsernameForm :profile="profile" />
            <RolesForm :roles="roles" />
            <SubjectsForm :subjects="subjects" :suggested-subjects="suggestedSubjects" />
            <InterestsForm :interests="interests" />
            <SectionEditor v-if="contact" :section="contact" :countries="countries" />
        </div>
    </ProfileEditor>
</template>
