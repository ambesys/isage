<script setup>
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ name: String, username: String });
const form = useForm({});
</script>

<template>
    <AppLayout :title="`Block ${props.name}?`">
        <form class="form-card space-y-5" @submit.prevent="form.post(`/app/network/block/${props.username}`)">
            <div>
                <p class="font-semibold">While you are signed in, you and {{ props.name }} will not:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-ink-muted">
                    <li>see each other's profile</li>
                    <li>find each other in search or member lists</li>
                </ul>
            </div>
            <p class="border-l-2 border-warn pl-4 text-ink-muted"><strong class="text-ink">One limit:</strong> anyone can see a public profile without signing in, and that includes {{ props.name }}. To prevent this, set your profile to members only on <a href="/app/profile/visibility" class="text-brand underline">your profile page</a>.</p>
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary" :disabled="form.processing">Block this member</button>
                <a :href="`/profile/${props.username}`" class="btn-secondary">Cancel</a>
            </div>
        </form>
        <template #aside>
            <InfoCard title="Good to know"><p>We do not tell {{ props.name }}. You can unblock them at any time under My network → Blocked.</p></InfoCard>
        </template>
    </AppLayout>
</template>
