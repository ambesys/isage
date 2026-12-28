<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import InfoCard from '../../../components/InfoCard.vue';
import SettingsPage from '../../../components/SettingsPage.vue';
import { useUnsaved } from '../../../unsaved';
import NotificationChoices from '../../../components/NotificationChoices.vue';

const props = defineProps({ preferences: Array });
const form = useForm({
    preferences: Object.fromEntries(props.preferences.map((p) => [p.type, { mail: p.mail, in_app: p.in_app }])),
});
useUnsaved(() => form.isDirty && !form.processing);
const groups = computed(() => {
    const out = {};
    for (const p of props.preferences) (out[p.group] ??= []).push(p);
    return out;
});
</script>

<template>
    <SettingsPage tab="Notifications">
        <form class="card space-y-6" @submit.prevent="form.put('/app/settings/notifications', { preserveScroll: true })">
            <p class="text-sm text-ink-muted">Choose how we tell you about each kind of event. Security, account-status and data-request messages are always sent.</p>
            <fieldset v-for="(items, group) in groups" :id="group.toLowerCase()" :key="group" class="scroll-mt-24">
                <legend class="text-lg font-semibold">{{ group }}</legend>
                <NotificationChoices v-model="form.preferences" :items="items" />
            </fieldset>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <InfoCard title="Fewer requests?"><p>You can stop connection requests under <Link href="/app/settings/privacy" class="text-brand underline">Privacy</Link>.</p></InfoCard>
            <InfoCard title="Your notifications"><p><Link href="/app/notifications" class="text-brand underline">See everything we told you</Link></p></InfoCard>
        </template>
    </SettingsPage>
</template>
