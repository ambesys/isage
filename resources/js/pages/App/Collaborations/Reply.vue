<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import Field from '../../../components/Field.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ post: Object, email: String, obstacle: String });
const form = useForm({ message: '', adult: false });
const back = `/collaborations/${props.post.id}`;
</script>

<template>
    <AppLayout :title="`Reply to ${props.post.author}`">
        <div v-if="props.obstacle" class="form-card space-y-5">
            <p>{{ props.obstacle }}</p>
            <div class="flex flex-wrap gap-3"><a href="/app/profile/basics" class="btn-primary">Your profile</a><a :href="back" class="btn-secondary">Back</a></div>
        </div>
        <form v-else class="form-card space-y-5" @submit.prevent="form.post(`/app/network/collaborations/${props.post.id}/reply`)">
            <p>Their request: <strong>{{ props.post.title }}</strong></p>
            <Field v-model="form.message" type="textarea" label="Your message" required :maxlength="1500" :error="form.errors.message" help="Say why it interests you and what you bring. You can reply once." />
            <p class="border-l-2 border-line pl-4 text-sm">If {{ props.post.author }} accepts, you see each other's e-mail address. Yours is <strong class="break-words">{{ props.email }}</strong>.</p>
            <Field v-model="form.adult" type="checkbox" label="I am 18 or over" :error="form.errors.adult" />
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary" :disabled="form.processing">Send reply</button>
                <a :href="back" class="btn-secondary">Cancel</a>
            </div>
        </form>
        <template #aside>
            <InfoCard title="Who reads it?"><p>Only the author. Our staff read it if the author reports it.</p></InfoCard>
            <InfoCard title="Keep it safe"><p>Do not share unpublished results or pay anyone. You can withdraw your reply until it is answered.</p></InfoCard>
        </template>
    </AppLayout>
</template>
