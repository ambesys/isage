<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Field from '../../../components/Field.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ publication: Object, kinds: Array, members: Array });
const form = useForm({ kind: 'details', member: null, message: '' });
const send = () => form.post(`/app/publications/${props.publication.id}/report`);
</script>

<template>
    <AppLayout title="Report a problem">
        <p class="mb-4 text-sm"><a :href="publication.url" class="text-brand underline">← Back to the publication</a></p>
        <form class="form-card space-y-5" @submit.prevent="send">
            <p class="break-words font-semibold">{{ publication.title }}</p>
            <Field v-model="form.kind" type="select" label="What is wrong?" :options="members.length ? kinds : kinds.filter((k) => k.value === 'details')" :error="form.errors.kind" />
            <Field v-if="form.kind === 'not_author'" v-model="form.member" type="select" label="Which member?" :options="members" placeholder="Choose a member" required :error="form.errors.member" />
            <Field v-model="form.message" type="textarea" label="What should we know?" required :maxlength="2000" :error="form.errors.message"
                :help="form.kind === 'details' ? 'Say what is wrong and what it should be.' : 'Tell us how you know. A link helps.'" />
            <button class="btn-primary" :disabled="form.processing">Send report</button>
        </form>
        <template #aside>
            <InfoCard title="What happens next"><p>Our staff read your report and tell you the result. We do not tell the other member who sent it.</p></InfoCard>
            <InfoCard title="Wrong details"><p v-if="publication.source">The details come from {{ publication.source }}. If they are wrong there, the publisher has to correct them.</p><p v-else>A member typed these details, because the publication has no DOI. Our staff can hide it until they are right.</p></InfoCard>
        </template>
    </AppLayout>
</template>
