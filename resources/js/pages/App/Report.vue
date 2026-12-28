<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import Field from '../../components/Field.vue';
import InfoCard from '../../components/InfoCard.vue';

const props = defineProps({ name: String, username: String, reasons: Array, blocked: Boolean, post: Object });
const form = useForm({ reason: null, details: '', post: props.post?.id });
</script>

<template>
    <AppLayout :title="`Report ${props.name}`">
        <form class="form-card space-y-5" @submit.prevent="form.post(`/app/report/${props.username}`)">
            <p v-if="props.post"><template v-if="props.post.kind === 'reply'">You are reporting their reply to:</template><template v-else>You are reporting this {{ props.post.kind }}:</template> <strong>{{ props.post.title }}</strong></p>
            <Field v-model="form.reason" type="select" label="What is wrong?" :options="reasons" placeholder="Choose a reason" required :error="form.errors.reason" />
            <Field v-model="form.details" type="textarea" label="What should we know?" required :maxlength="2000" :error="form.errors.details" help="Say what you saw and where. A link helps." />
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary" :disabled="form.processing">Send report</button>
                <a :href="blocked ? '/app/settings/privacy#blocked' : props.post ? props.post.url : `/profile/${props.username}`" class="btn-secondary">Cancel</a>
            </div>
        </form>
        <template #aside>
            <InfoCard title="What happens next"><p>Our staff read your report and tell you when they are done. We never tell {{ props.name }} who sent it.</p></InfoCard>
            <InfoCard v-if="!blocked" title="Do you want distance?"><p>You can also <a :href="`/app/network/block/${props.username}`" class="text-brand underline">block {{ props.name }}</a>. Send your report first.</p></InfoCard>
            <InfoCard title="Is someone in danger?"><p>Please call your local emergency services. We do not read reports around the clock.</p></InfoCard>
        </template>
    </AppLayout>
</template>
