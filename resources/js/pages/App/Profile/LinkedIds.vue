<script setup>
import { Link } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import SectionEditor from '../../../components/SectionEditor.vue';

defineProps({ section: Object, orcid: Object });
</script>

<template>
    <ProfileEditor tab="Linked IDs">
        <SectionEditor :section="section" />
        <template #aside>
            <InfoCard v-if="orcid.connected" title="ORCID is connected">
                <p>You signed in at ORCID and proved that <span class="font-mono">{{ orcid.connected }}</span> is yours. If you change it in the list, the proof ends.</p>
                <p><a href="/app/settings/security#sign-in-h" class="text-brand underline">Manage it under Settings → Security</a></p>
            </InfoCard>
            <InfoCard v-else-if="orcid.available" title="Connect your ORCID iD">
                <p>Sign in at ORCID to prove that an iD is yours. It replaces an iD that you typed, and your profile shows it as authenticated. We keep only the iD. We cannot read or change your ORCID record.</p>
                <p><a href="/app/settings/security#sign-in-h" class="btn-secondary">Connect ORCID under Security</a></p>
            </InfoCard>
        </template>
    </ProfileEditor>
</template>
