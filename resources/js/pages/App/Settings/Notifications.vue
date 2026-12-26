<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import NotificationChoices from '../../../components/NotificationChoices.vue';
import SettingsMenu from '../../../components/SettingsMenu.vue';

const props = defineProps({ preferences: Array });
const form = useForm({
    preferences: Object.fromEntries(props.preferences.map((p) => [p.type, { mail: p.mail, in_app: p.in_app }])),
});
const groups = computed(() => {
    const out = {};
    for (const p of props.preferences) (out[p.group] ??= []).push(p);
    return out;
});
</script>

<template>
    <AppLayout title="Notification settings">
        <form class="card space-y-6" @submit.prevent="form.put('/app/settings/notifications', { preserveScroll: true })">
            <p class="text-sm text-ink-muted">Choose how we tell you about each kind of event. Security, account-status and data-request messages are always sent.</p>
            <fieldset v-for="(items, group) in groups" :key="group">
                <legend class="text-lg font-semibold">{{ group }}</legend>
                <NotificationChoices v-model="form.preferences" :items="items" />
            </fieldset>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <SettingsMenu />
        </template>
    </AppLayout>
</template>
