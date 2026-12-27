<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import SettingsMenu from '../../../components/SettingsMenu.vue';
import InfoCard from '../../../components/InfoCard.vue';
import DirectoryLink from '../../../components/DirectoryLink.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ preferences: Object });
const form = useForm({ ...props.preferences });
</script>

<template>
    <AppLayout title="Privacy">
        <form class="form-card space-y-5" @submit.prevent="form.put('/app/settings/privacy', { preserveScroll: true })">
            <Field v-model="form.indexing_opt_in" type="checkbox" label="Allow search engines to index my public profile" />
            <p class="-mt-3 text-sm text-ink-muted">Off by default. Only sections you have made public can ever be indexed. Your choice is recorded. Search engines may list your profile once your account is 7 days old and the profile publicly shows a headline, role, country, a subject or interest, and a workplace or a bio of at least 200 characters. Member and publication lists always stay out of search engines.</p>
            <Field v-model="form.show_in_directories" type="checkbox" label="Show me in member directories" />
            <p class="-mt-3 text-sm text-ink-muted">On by default. Lists you in <DirectoryLink to="/researchers">Researchers</DirectoryLink> or <DirectoryLink to="/educators">Educators</DirectoryLink>, depending on your roles. Your profile and section settings still decide who sees what.</p>
            <fieldset class="space-y-3 border-t border-line pt-5">
                <legend class="sr-only">Reviewer and expert finder</legend>
                <p class="font-semibold">Let other members find me as</p>
                <Field v-model="form.open_to_review" type="checkbox" label="A peer reviewer" />
                <Field v-model="form.open_to_expert_requests" type="checkbox" label="An expert, for example for talks, advice or the media" />
                <p class="text-sm text-ink-muted">Off by default. Lists you in <DirectoryLink to="/experts">Find a reviewer or expert</DirectoryLink>, which only signed-in members can open. It works only while you are shown in member directories. Add a subject to your profile so that others can find you by field.</p>
                <p v-if="!form.show_in_directories && (form.open_to_review || form.open_to_expert_requests)" class="text-sm text-warn" role="status">Turn on "Show me in member directories" as well, or nobody will find you.</p>
            </fieldset>
            <div class="space-y-2 border-t border-line pt-5">
                <Field v-model="form.accepts_connection_requests" type="checkbox" label="Let other members ask to connect with me" />
                <p class="text-sm text-ink-muted">On by default. You decide about each request, and you can always ask others yourself.</p>
            </div>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <SettingsMenu />
            <InfoCard title="Each section of your profile"><p>You choose who sees each section on <Link href="/app/profile" class="text-brand underline">your profile page</Link>.</p></InfoCard>
        </template>
    </AppLayout>
</template>
