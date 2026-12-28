<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import DirectoryLink from '../../../components/DirectoryLink.vue';
import Field from '../../../components/Field.vue';
import { useUnsaved } from '../../../unsaved';

const props = defineProps({ visibility: String, sections: Array, visibilityOptions: Array, preferences: Object });
const who = useForm({ visibility: props.visibility, sections: Object.fromEntries(props.sections.map((s) => [s.key, s.visibility])) });
const found = useForm({ ...props.preferences });
useUnsaved(() => [who, found].some((f) => f.isDirty && !f.processing));
</script>

<template>
    <ProfileEditor tab="Visibility">
        <div class="space-y-6">
            <form class="form-card" @submit.prevent="who.put('/app/profile/visibility', { preserveScroll: true })">
                <h2 id="h-sections" class="scroll-mt-24 text-xl font-semibold">Who sees your profile</h2>
                <Field v-model="who.visibility" class="mt-4" type="select" label="The whole profile" :options="{ public: 'Everyone (public)', members: 'Signed-in members only', private: 'Only me' }" :error="who.errors.visibility" />
                <p class="mt-6 text-sm text-ink-muted">Then choose for each section. A section is never shown to more people than the whole profile. "Connections only" means members you are connected with.</p>
                <table class="mt-3 w-full text-sm">
                    <thead><tr class="text-left text-ink-subtle"><th class="py-2">Section</th><th>Visible to</th><th><span class="sr-only">Edit</span></th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="s in sections" :key="s.key">
                            <td class="py-2 pr-2">{{ s.label }}</td>
                            <td>
                                <select v-model="who.sections[s.key]" :aria-label="`Visibility of ${s.label}`" class="max-w-full rounded-md border border-line bg-paper px-2 py-1">
                                    <option v-for="o in visibilityOptions" :key="o.value" :value="o.value">{{ o.label }}</option>
                                </select>
                            </td>
                            <td class="pl-2 text-right"><Link :href="s.edit_url" class="text-brand underline">Edit<span class="sr-only"> {{ s.label }}</span></Link></td>
                        </tr>
                    </tbody>
                </table>
                <button class="btn-primary mt-4" :disabled="who.processing">Save visibility</button>
            </form>

            <form class="form-card space-y-5" @submit.prevent="found.put('/app/settings/privacy', { preserveScroll: true })">
                <h2 id="h-found" class="scroll-mt-24 text-xl font-semibold">How people find you</h2>
                <Field v-model="found.indexing_opt_in" type="checkbox" label="Allow search engines to index my public profile" />
                <p class="-mt-3 text-sm text-ink-muted">Off by default. Only sections you have made public can ever be indexed. Your choice is recorded. Search engines may list your profile once your account is 7 days old and the profile publicly shows a headline, role, country, a subject or interest, and a workplace or a bio of at least 200 characters. Member and publication lists always stay out of search engines.</p>
                <Field v-model="found.show_in_directories" type="checkbox" label="Show me in member directories" />
                <p class="-mt-3 text-sm text-ink-muted">On by default. Lists you in <DirectoryLink to="/researchers">Researchers</DirectoryLink> or <DirectoryLink to="/educators">Educators</DirectoryLink>, depending on your roles. Your profile and section settings still decide who sees what.</p>
                <fieldset class="space-y-3 border-t border-line pt-5">
                    <legend class="sr-only">Reviewer and expert finder</legend>
                    <p class="font-semibold">Let other members find me as</p>
                    <Field v-model="found.open_to_review" type="checkbox" label="A peer reviewer" />
                    <Field v-model="found.open_to_expert_requests" type="checkbox" label="An expert, for example for talks, advice or the media" />
                    <p class="text-sm text-ink-muted">Off by default. Lists you in <DirectoryLink to="/experts">Find a reviewer or expert</DirectoryLink>, which only signed-in members can open. It works only while you are shown in member directories. Add a subject to your profile so that others can find you by field.</p>
                    <p v-if="!found.show_in_directories && (found.open_to_review || found.open_to_expert_requests)" class="text-sm text-warn" role="status">Turn on "Show me in member directories" as well, or nobody will find you.</p>
                </fieldset>
                <button class="btn-primary" :disabled="found.processing">Save</button>
            </form>
        </div>
        <template #aside>
            <InfoCard title="How others see it">
                <p>Check the result with someone else's eyes. Save first.</p>
                <p class="grid gap-2"><a href="/app/profile/preview?as=public" class="btn-secondary">As a visitor</a><a href="/app/profile/preview?as=member" class="btn-secondary">As a member</a><a href="/app/profile/preview?as=connection" class="btn-secondary">As a connection</a></p>
            </InfoCard>
            <InfoCard title="Who may contact you"><p>Connection requests are under <Link href="/app/settings/privacy" class="text-brand underline">Settings → Privacy</Link>.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
