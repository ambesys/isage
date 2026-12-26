<script setup>
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Field from '../../../components/Field.vue';
import SubjectPicker from '../../../components/SubjectPicker.vue';

const props = defineProps({
    profile: Object, roles: Object, interests: Array, subjects: Array, suggestedSubjects: Array, sections: Array, visibilityOptions: Array,
    countries: Object, languages: Object, checklist: Array, score: Number,
});

const basics = useForm({
    given_name: props.profile.given_name, family_name: props.profile.family_name, headline: props.profile.headline,
    bio: props.profile.bio, country_code: props.profile.country_code, city: props.profile.city,
    primary_language: props.profile.primary_language, visibility: props.profile.visibility,
});
const username = useForm({ username: props.profile.username });
const roleForm = useForm({ roles: [...props.roles.selected], primary: props.roles.primary });
const subjectForm = useForm({ subjects: [...props.subjects] });
const saveSubjects = () => subjectForm.transform((d) => ({ subjects: d.subjects.map((s) => s.slug) })).put('/app/profile/subjects', opt);
const interestForm = useForm({ interests: [...props.interests] });
const newInterest = ref('');
const visibilityForm = useForm({ sections: Object.fromEntries(props.sections.map((s) => [s.key, s.visibility])) });
const photo = useForm({ photo: null });

function addInterest() {
    const v = newInterest.value.trim();
    if (v && !interestForm.interests.includes(v) && interestForm.interests.length < 15) interestForm.interests.push(v);
    newInterest.value = '';
}
function uploadPhoto(e) {
    photo.photo = e.target.files[0];
    photo.post('/app/profile/photo', { forceFormData: true, preserveScroll: true, onFinish: () => (e.target.value = '') });
}
const removePhoto = () => photo.delete('/app/profile/photo', { preserveScroll: true });
const opt = { preserveScroll: true };
</script>

<template>
    <AppLayout title="My profile">
        <div class="space-y-6">
            <section class="card" aria-labelledby="h-photo">
                <h2 id="h-photo" class="text-xl font-semibold">Photo</h2>
                <div class="mt-4 flex items-center gap-4">
                    <img v-if="profile.photo_url" :src="profile.photo_url" alt="Your profile photo" class="h-20 w-20 rounded-full object-cover" />
                    <label class="btn-secondary cursor-pointer">
                        Upload photo <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="uploadPhoto" />
                    </label>
                    <button v-if="profile.photo_url" type="button" class="text-sm text-bad underline" @click="removePhoto">Remove</button>
                </div>
                <p class="mt-2 text-xs text-ink-subtle">JPEG, PNG or WebP, up to 4 MB. Location and camera metadata are removed.</p>
                <p v-if="photo.errors.photo" class="text-sm text-bad">{{ photo.errors.photo }}</p>
            </section>

            <form class="form-card space-y-5" @submit.prevent="basics.put('/app/profile/basics', opt)">
                <h2 id="h-basics" class="text-xl font-semibold">Basic information</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="basics.given_name" label="Given name(s)" required :error="basics.errors.given_name" />
                    <Field v-model="basics.family_name" label="Family name" :error="basics.errors.family_name" />
                </div>
                <Field v-model="basics.headline" label="Professional headline" :maxlength="220" placeholder="e.g. Associate Professor of Chemistry researching catalysis" :error="basics.errors.headline" />
                <Field v-model="basics.bio" type="textarea" label="About" :maxlength="5000" :error="basics.errors.bio" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="basics.country_code" type="select" label="Country" :options="countries" :error="basics.errors.country_code" />
                    <Field v-model="basics.city" label="City" :error="basics.errors.city" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <Field v-model="basics.primary_language" type="select" label="Primary language" :options="languages" :error="basics.errors.primary_language" />
                    <Field v-model="basics.visibility" type="select" label="Who can see my profile" :options="{ public: 'Everyone (public)', members: 'Signed-in members only', private: 'Only me' }" :error="basics.errors.visibility" />
                </div>
                <button class="btn-primary" :disabled="basics.processing">Save</button>
            </form>

            <form class="form-card space-y-3" @submit.prevent="username.put('/app/profile/username', opt)">
                <h2 id="h-address" class="text-xl font-semibold">Profile address</h2>
                <Field v-model="username.username" label="Username" :error="username.errors.username" help="Your profile address. If you change it, the old address redirects to the new one. You can change it twice a year." />
                <button class="btn-secondary" :disabled="username.processing">Change username</button>
            </form>

            <form class="form-card" @submit.prevent="roleForm.put('/app/profile/roles', opt)">
                <h2 id="h-roles" class="text-xl font-semibold">Academic roles</h2>
                <p class="mt-1 text-sm text-ink-muted">Select all roles that apply, and mark your primary role.</p>
                <p v-if="roleForm.errors.roles || roleForm.errors.primary" class="mt-2 text-sm text-bad">{{ roleForm.errors.roles || roleForm.errors.primary }}</p>
                <div class="mt-4 grid gap-6 sm:grid-cols-2">
                    <div v-for="g in roles.groups" :key="g.group">
                        <p class="eyebrow">{{ g.label }}</p>
                        <ul class="mt-2 space-y-1 text-sm">
                            <li v-for="r in g.roles" :key="r.code" class="flex items-center justify-between gap-2">
                                <label class="flex items-center gap-2"><input v-model="roleForm.roles" type="checkbox" :value="r.code" /> {{ r.name }}</label>
                                <label class="flex items-center gap-1 text-xs text-ink-subtle"><input v-model="roleForm.primary" type="radio" :value="r.code" :disabled="!roleForm.roles.includes(r.code)" /> primary</label>
                            </li>
                        </ul>
                    </div>
                </div>
                <button class="btn-primary mt-5" :disabled="roleForm.processing">Save roles</button>
            </form>

            <form class="form-card space-y-4" @submit.prevent="saveSubjects">
                <h2 id="h-subjects" class="text-xl font-semibold">Subjects</h2>
                <p class="text-sm text-ink-muted">Choose up to 5 from the list. The first one is your main subject.</p>
                <SubjectPicker v-model="subjectForm.subjects" :suggestions="suggestedSubjects" />
                <p v-if="Object.keys(subjectForm.errors).length" class="text-sm text-bad" role="alert">{{ Object.values(subjectForm.errors)[0] }}</p>
                <button class="btn-primary" :disabled="subjectForm.processing">Save subjects</button>
            </form>

            <form class="form-card" @submit.prevent="interestForm.put('/app/profile/interests', opt)">
                <h2 id="h-interests" class="text-xl font-semibold">Research interests</h2>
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
                <button class="btn-primary mt-4" :disabled="interestForm.processing">Save interests</button>
            </form>

            <form class="form-card" @submit.prevent="visibilityForm.put('/app/profile/visibility', opt)">
                <h2 id="h-sections" class="text-xl font-semibold">Sections &amp; visibility</h2>
                <p class="mt-1 text-sm text-ink-muted">Choose who can see each section. "Connections only" takes effect when connections launch; until then it behaves like "Only me".</p>
                <table class="mt-4 w-full text-sm">
                    <thead><tr class="text-left text-ink-subtle"><th class="py-2">Section</th><th>Visible to</th><th></th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="s in sections" :key="s.key">
                            <td class="py-2">{{ s.label }}</td>
                            <td>
                                <select v-model="visibilityForm.sections[s.key]" :aria-label="`Visibility of ${s.label}`" class="rounded-md border border-line px-2 py-1">
                                    <option v-for="o in visibilityOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                                </select>
                            </td>
                            <td class="text-right"><Link v-if="s.edit_url" :href="s.edit_url" class="text-brand underline">Edit entries</Link></td>
                        </tr>
                    </tbody>
                </table>
                <button class="btn-primary mt-4" :disabled="visibilityForm.processing">Save visibility</button>
            </form>
        </div>
        <template #aside>
            <section class="card">
                <h2 class="eyebrow">Your public page</h2>
                <div class="mt-3 grid gap-2">
                    <a :href="profile.public_url" class="btn-primary">View public profile</a>
                    <a href="/app/profile/preview?as=public" class="btn-secondary">Preview as a visitor</a>
                    <a href="/app/profile/preview?as=member" class="btn-secondary">Preview as a member</a>
                </div>
            </section>
            <nav class="card hidden lg:block" aria-labelledby="edit-contents">
                <h2 id="edit-contents" class="eyebrow">On this page</h2>
                <ul class="mt-2 text-sm">
                    <li v-for="(label, id) in { photo: 'Photo', basics: 'Basic information', address: 'Profile address', roles: 'Academic roles', subjects: 'Subjects', interests: 'Research interests', sections: 'Sections & visibility' }" :key="id"><a :href="`#h-${id}`" class="block py-1 hover:text-brand hover:underline">{{ label }}</a></li>
                </ul>
            </nav>
            <section class="card">
                <h2 class="eyebrow">Add entries</h2>
                <ul class="mt-2 text-sm"><li v-for="s in sections.filter((x) => x.edit_url)" :key="s.key"><Link :href="s.edit_url" class="block py-1 text-brand underline">{{ s.label }}</Link></li></ul>
            </section>
        </template>
    </AppLayout>
</template>
