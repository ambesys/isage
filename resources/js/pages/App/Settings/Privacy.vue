<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import SettingsMenu from '../../../components/SettingsMenu.vue';
import InfoCard from '../../../components/InfoCard.vue';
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
            <p class="-mt-3 text-sm text-ink-muted">On by default. Lists you in <a href="/researchers" class="text-brand underline">Researchers</a> or <a href="/educators" class="text-brand underline">Educators</a>, depending on your roles. Your profile and section settings still decide who sees what.</p>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <SettingsMenu />
            <InfoCard title="Each section of your profile"><p>You choose who sees each section on <Link href="/app/profile" class="text-brand underline">your profile page</Link>.</p></InfoCard>
        </template>
    </AppLayout>
</template>
