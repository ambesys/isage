<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ name: String, username: String, reasons: Object, obstacle: String });
const form = useForm({ reason: null });
</script>

<template>
    <AppLayout :title="`Connect with ${props.name}`">
        <div v-if="props.obstacle" class="form-card space-y-5">
            <p>{{ props.obstacle }}</p>
            <div class="flex flex-wrap gap-3">
                <a href="/app/profile/basics" class="btn-primary">Your profile</a>
                <a :href="`/profile/${props.username}`" class="btn-secondary">Back</a>
            </div>
        </div>
        <form v-else class="form-card space-y-5" @submit.prevent="form.post(`/app/network/connect/${props.username}`)">
            <fieldset class="space-y-3">
                <legend class="mb-3 font-semibold">Why would you like to connect?</legend>
                <label v-for="(label, key) in props.reasons" :key="key" class="flex items-center gap-3">
                    <input v-model="form.reason" type="radio" name="reason" :value="key" required :aria-describedby="form.errors.reason ? 'reason-error' : undefined" />
                    {{ label }}
                </label>
            </fieldset>
            <p v-if="form.errors.reason" id="reason-error" class="text-sm text-bad" role="alert">{{ form.errors.reason }}</p>
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary" :disabled="form.processing">Send request</button>
                <a :href="`/profile/${props.username}`" class="btn-secondary">Cancel</a>
            </div>
        </form>
        <template #aside>
            <InfoCard title="What connecting does"><p>You both see the profile sections that the other shows to "Connections only". Nobody else sees that you are connected.</p></InfoCard>
            <InfoCard title="Want to follow instead?"><p>Following needs no answer. Use the Follow button on the profile.</p></InfoCard>
        </template>
    </AppLayout>
</template>
