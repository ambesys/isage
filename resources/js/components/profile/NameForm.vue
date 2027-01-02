<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Field from '../Field.vue';
import { useUnsaved } from '../../unsaved';

const props = defineProps({ profile: { type: Object, required: true }, name: { type: Object, required: true }, open: Boolean });
const nameForm = useForm({ given_name: props.profile.given_name, family_name: props.profile.family_name, name_latin: props.name.latin, reason: '' });
const changing = ref(props.open);
const askForName = () => nameForm.post('/app/profile/name-change', { preserveScroll: true, onSuccess: () => { changing.value = false; nameForm.reset('reason'); } });
const withdrawName = () => nameForm.delete('/app/profile/name-change', { preserveScroll: true });
useUnsaved(() => nameForm.isDirty && !nameForm.processing);
</script>

<template>
    <section class="form-card space-y-4" aria-labelledby="h-name">
        <h2 id="h-name" class="scroll-mt-24 text-xl font-semibold">Name</h2>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 break-words">
                <p class="text-lg font-semibold">{{ name.full }}</p>
                <p v-if="name.latin" class="text-sm">In Latin letters: {{ name.latin }}</p>
                <p class="mt-1 text-sm text-ink-muted">Shown on your profile, certificate and membership card. You chose it when you joined. Changes need our approval.</p>
            </div>
            <button v-if="!name.pending && !changing" type="button" class="btn-secondary" @click="changing = true">Ask for a change</button>
        </div>
        <p v-if="name.needs_latin && !name.pending" class="text-sm text-warn">We cannot print this script on a certificate yet. Ask for a change and add your name in Latin letters.</p>
        <div v-if="name.pending" class="rounded-md bg-paper-alt p-4 text-sm">
            <p class="font-semibold">Waiting for our check since {{ name.pending.since }}</p>
            <p class="mt-1 break-words">{{ name.pending.name }}<template v-if="name.pending.latin"> · in Latin letters: {{ name.pending.latin }}</template></p>
            <button type="button" class="mt-2 text-brand underline" :disabled="nameForm.processing" @click="withdrawName">Withdraw this request</button>
        </div>
        <p v-if="name.declined && !changing" class="rounded-md bg-paper-alt p-4 text-sm"><strong>We did not change your name to {{ name.declined.name }}.</strong> {{ name.declined.note }}</p>
        <form v-if="changing && !name.pending" class="space-y-5 border-t border-line pt-4" @submit.prevent="askForName">
            <div class="grid gap-5 sm:grid-cols-2">
                <Field v-model="nameForm.given_name" label="Given name(s)" required :maxlength="100" :error="nameForm.errors.given_name" />
                <Field v-model="nameForm.family_name" label="Family name" :maxlength="100" :error="nameForm.errors.family_name" />
            </div>
            <Field v-model="nameForm.name_latin" label="Full name in Latin letters (optional)" :maxlength="200" :error="nameForm.errors.name_latin" help="Only if your name uses another script, such as Arabic, Devanagari, Chinese or Japanese. We print it on your certificate and show it on your profile." />
            <Field v-model="nameForm.reason" type="textarea" label="Why is the change needed?" required :maxlength="1000" :error="nameForm.errors.reason" help="For example: a spelling mistake, a marriage, or the same name in Latin letters." />
            <div class="flex flex-wrap gap-3">
                <button class="btn-primary" :disabled="nameForm.processing">Send for approval</button>
                <button type="button" class="btn-secondary" @click="changing = false">Cancel</button>
            </div>
        </form>
    </section>
</template>
