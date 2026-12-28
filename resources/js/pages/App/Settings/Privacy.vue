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
            <div class="space-y-2">
                <Field v-model="form.accepts_connection_requests" type="checkbox" label="Let other members ask to connect with me" />
                <p class="text-sm text-ink-muted">On by default. You decide about each request, and you can always ask others yourself.</p>
            </div>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <SettingsMenu />
            <InfoCard title="Who sees your profile"><p>Sections, search engines, directories and the reviewer finder are under <Link href="/app/profile/visibility" class="text-brand underline">Edit profile → Visibility</Link>.</p></InfoCard>
        </template>
    </AppLayout>
</template>
