<script setup>
// "Your authority": shared by registering a new organization and claiming a page.
import Field from './Field.vue';

defineProps({ form: Object });
</script>

<template>
    <section class="form-card space-y-5">
        <h2 class="text-xl font-semibold">Your authority</h2>
        <Field v-model="form.claimant_position" label="Your position at this organization" required :error="form.errors.claimant_position" />
        <Field v-model="form.claimant_work_email" type="email" label="Your work e-mail at this organization" help="An address on the organization's own domain makes review faster. It is not shown publicly." :error="form.errors.claimant_work_email" />
        <Field v-model="form.statement" type="textarea" label="Anything reviewers should know" :maxlength="2000" :error="form.errors.statement" />
        <Field v-model="form.authority_confirmed" type="checkbox" label="I confirm I am authorised to represent this organization." :error="form.errors.authority_confirmed" />
    </section>
</template>
