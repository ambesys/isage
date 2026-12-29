<script setup>
// "Is it really you?" in a form: the password, or for members without one a
// link that lets them sign in again with Google or ORCID and come back.
import Field from './Field.vue';

defineProps({ identity: { type: Object, required: true }, page: { type: String, required: true }, label: { type: String, default: 'Your password' }, error: { type: String, default: null } });
const model = defineModel({ type: String });
</script>

<template>
    <Field v-if="identity.has_password" v-model="model" type="password" :label="label" required autocomplete="current-password" :error="error" />
    <div v-else-if="!identity.confirmed || error" class="space-y-3 rounded-md border border-line bg-paper-alt p-4 text-sm">
        <p :class="error ? 'text-bad' : ''" :role="error ? 'alert' : null">{{ error ?? 'You have no password here, so please confirm first that it is you.' }}</p>
        <a :href="`/app/settings/confirm/${page}`" class="btn-secondary">Confirm that it is you</a>
    </div>
</template>
