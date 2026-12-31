<script setup>
import { computed, reactive } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import { ask } from '../../../ask.js';
import { provideProfileTarget } from '../../../profileTarget.js';
import { useUnsaved } from '../../../unsaved';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';
import SectionEditor from '../../../components/SectionEditor.vue';
import AboutForm from '../../../components/profile/AboutForm.vue';
import InterestsForm from '../../../components/profile/InterestsForm.vue';
import RolesForm from '../../../components/profile/RolesForm.vue';
import SubjectsForm from '../../../components/profile/SubjectsForm.vue';

const props = defineProps({ member: Object, profile: Object, roles: Object, subjects: Array, interests: Array, sections: Array, countries: Object, languages: Object, titles: Array });
const base = `/admin/members/${props.member.ulid}/profile`;
const why = reactive({ staff_reason: '', staff_agreed: false });
const extra = () => ({ ...why });
provideProfileTarget({ base, staff: true, extra });

const errors = computed(() => usePage().props.errors ?? {});
const name = useForm({ given_name: props.profile.given_name, family_name: props.profile.family_name, name_latin: props.member.name_latin });
const saveName = () => name.transform((d) => ({ ...d, ...extra() })).put(`${base}/name`, { preserveScroll: true });
useUnsaved(() => name.isDirty && !name.processing);
const photo = useForm({});
async function removePhoto() {
    if (await ask('Remove this photo?\nThe member can upload a new one.', 'Remove', { danger: true })) photo.transform(extra).delete(`${base}/photo`, { preserveScroll: true });
}
</script>

<template>
    <AdminLayout :title="`Edit profile: ${member.name}`">
        <p class="-mt-4 mb-6 flex flex-wrap gap-x-5 text-sm"><Link :href="`/admin/members/${member.ulid}`" class="text-brand underline">Member's page</Link><a :href="member.profile_url" class="text-brand underline">Public profile</a></p>
        <div class="space-y-6">
            <section class="card sticky top-16 z-10 space-y-3 sm:top-20" aria-labelledby="h-why">
                <h2 id="h-why" class="text-lg font-semibold">Why do you change this profile?</h2>
                <div>
                    <label for="why" class="sr-only">Reason</label>
                    <input id="why" v-model="why.staff_reason" type="text" maxlength="500" placeholder="For example: the member asked us to correct the spelling" class="w-full rounded-md border border-line px-3 py-2 text-sm" :aria-invalid="!!errors.staff_reason" aria-describedby="why-help" />
                    <p v-if="errors.staff_reason" role="alert" class="mt-1 text-sm text-bad">{{ errors.staff_reason }}</p>
                </div>
                <label class="flex items-start gap-2 text-sm"><input v-model="why.staff_agreed" type="checkbox" class="mt-1" /> The member asked for this change or agreed to it.</label>
                <p v-if="errors.staff_agreed" role="alert" class="text-sm text-bad">{{ errors.staff_agreed }}</p>
                <p id="why-help" class="text-xs text-ink-muted">Needed for every change below. The member gets a message with the reason each time you save.</p>
            </section>

            <form class="form-card space-y-5" @submit.prevent="saveName">
                <h2 class="text-xl font-semibold">Name</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="name.given_name" label="Given name(s)" required :maxlength="100" :error="name.errors.given_name" />
                    <Field v-model="name.family_name" label="Family name" :maxlength="100" :error="name.errors.family_name" />
                </div>
                <Field v-model="name.name_latin" label="Full name in Latin letters (optional)" :maxlength="200" :error="name.errors.name_latin" help="Only if the name uses another script. It is printed on the certificate." />
                <button class="btn-primary" :disabled="name.processing">Save name</button>
            </form>
            <section v-if="profile.photo_url" class="card">
                <h2 class="text-xl font-semibold">Photo</h2>
                <div class="mt-4 flex items-center gap-4"><img :src="profile.photo_url" :alt="`Photo of ${member.name}`" class="size-20 rounded-full object-cover" /><button type="button" class="text-sm text-bad underline" @click="removePhoto">Remove</button></div>
            </section>
            <AboutForm :profile="profile" :countries="countries" :languages="languages" :titles="titles" />
            <RolesForm :roles="roles" />
            <SubjectsForm :subjects="subjects" />
            <InterestsForm :interests="interests" />
            <SectionEditor v-for="s in sections" :key="s.key" :section="s" :countries="countries" />
        </div>
    </AdminLayout>
</template>
