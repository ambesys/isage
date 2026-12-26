<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';
import NetworkTabs from '../../../components/NetworkTabs.vue';
import NotificationChoices from '../../../components/NotificationChoices.vue';

const props = defineProps({ preferences: Array });
const form = useForm({ preferences: Object.fromEntries(props.preferences.map((p) => [p.type, { mail: p.mail, in_app: p.in_app }])) });
</script>

<template>
    <AppLayout title="My network">
        <NetworkTabs />
        <form class="card space-y-6" @submit.prevent="form.put('/app/settings/notifications', { preserveScroll: true })">
            <div>
                <h2 class="text-xl font-semibold">What we tell you about</h2>
                <NotificationChoices v-model="form.preferences" :items="props.preferences" />
            </div>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <InfoCard title="Other notifications"><p>Everything else is under <Link href="/app/settings/notifications" class="text-brand underline">Notification settings</Link>.</p></InfoCard>
            <InfoCard title="No connection requests?"><p>You can turn them off under <Link href="/app/settings/privacy" class="text-brand underline">Privacy</Link>.</p></InfoCard>
        </template>
    </AppLayout>
</template>
