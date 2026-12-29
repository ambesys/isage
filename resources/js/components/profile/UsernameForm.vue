<script setup>
import { useForm } from '@inertiajs/vue3';
import Field from '../Field.vue';
import { send, useUnsaved } from '../../unsaved';

const props = defineProps({ profile: { type: Object, required: true } });
const username = useForm({ username: props.profile.username });
const save = () => send(username, 'put', '/app/profile/username');
useUnsaved(() => username.isDirty && !username.processing, save);
</script>

<template>
    <form class="form-card space-y-3" @submit.prevent="save">
        <h2 id="h-address" class="scroll-mt-24 text-xl font-semibold">Profile address</h2>
        <Field v-model="username.username" label="Username" :error="username.errors.username" help="Your profile address. If you change it, the old address redirects to the new one. You can change it twice a year." />
        <button class="btn-secondary" :disabled="username.processing">Change username</button>
    </form>
</template>
