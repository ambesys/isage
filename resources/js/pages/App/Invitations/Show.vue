<script setup>
import { router } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ token: String, invitation: Object });
const act = (a) => router.post(`/app/invitations/${props.token}/${a}`);
</script>

<template>
    <AppLayout title="Invitation">
        <div class="form-card space-y-4">
            <p><strong>{{ invitation.inviter ?? 'A representative' }}</strong> invited you to represent
                <a v-if="invitation.public_url" :href="invitation.public_url" class="text-brand underline">{{ invitation.organization }}</a><span v-else>{{ invitation.organization }}</span>
                as <strong>{{ invitation.role }}</strong>.</p>
            <p class="text-sm text-ink-muted">The invitation expires on {{ invitation.expires_at }}.</p>
            <div class="flex gap-2"><button type="button" class="btn-primary" @click="act('accept')">Accept</button><button type="button" class="btn-secondary" @click="act('decline')">Decline</button></div>
        </div>
        <template #aside>
            <InfoCard title="Before you accept"><p>Representatives can act for the organization here, according to their role. Accept only if the organization has authorised you.</p></InfoCard>
        </template>
    </AppLayout>
</template>
