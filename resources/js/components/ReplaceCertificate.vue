<script setup>
import { ask } from '../ask.js';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({ membership: { type: Object, required: true } });
const form = useForm({});
const replace = async () => {
    if (await ask('Replace this certificate with a new ID?\nThe link and QR code on every copy of the old certificate will show "replaced". You cannot undo this. You will need to download and share the new certificate.', 'Replace certificate', { danger: true })) form.post(`/app/membership/${props.membership.ulid}/replace`, { preserveScroll: true });
};
</script>

<template>
    <div class="text-sm text-ink-muted">
        <p>Shared a copy you want to cancel?
            <button type="button" class="text-brand underline disabled:cursor-not-allowed disabled:text-ink-subtle disabled:no-underline" :disabled="form.processing || membership.regenerations_left === 0" @click="replace">Replace with a new ID</button>
        </p>
        <p v-if="membership.regenerations_left === 0" class="mt-1 text-xs text-ink-subtle">You have used all certificate replacements for this 30-day period.</p>
        <p v-if="form.errors.certificate" role="alert" class="mt-1 text-bad">{{ form.errors.certificate }}</p>
    </div>
</template>
