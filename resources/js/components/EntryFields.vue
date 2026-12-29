<script setup>
// The fields of one profile entry. They come from the server (Modules\Profiles\Support\ProfileSections).
// "data" is the form or entry that holds the values: the fields change it directly.
import Field from './Field.vue';
import OrgPicker from './OrgPicker.vue';

const props = defineProps({ fields: { type: Array, required: true }, data: { type: Object, required: true }, errors: { type: Object, default: () => ({}) }, countries: { type: Object, default: () => ({}) } });
const err = (name) => props.errors[name] ?? props.errors[`${name}.name`];
const contactType = { email: 'email', phone: 'tel' };
const inputType = (t) => ({ month: 'month', year: 'number', url: 'url' })[t] ?? 'text';
</script>

<template>
    <template v-for="f in fields" :key="f.name">
        <OrgPicker v-if="f.type === 'organization'" v-model="data[f.name]" :label="f.label" :required="f.required" :error="err(f.name)" />
        <Field v-else-if="f.type === 'country'" v-model="data[f.name]" type="select" :label="f.label" :options="countries" :error="err(f.name)" />
        <Field v-else-if="f.type === 'select'" v-model="data[f.name]" type="select" :label="f.label" :options="f.options" :required="f.required" :error="err(f.name)" />
        <Field v-else-if="f.type === 'checkbox'" v-model="data[f.name]" type="checkbox" :label="f.label" />
        <Field v-else-if="f.type === 'textarea'" v-model="data[f.name]" type="textarea" :label="f.label" :maxlength="f.max" :error="err(f.name)" />
        <Field v-else-if="f.type === 'identifier'" v-model="data[f.name]" :label="f.label" :help="f.hints[data.type] ? `For example: ${f.hints[data.type]}` : null" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
        <Field v-else-if="f.type === 'contact'" v-model="data[f.name]" :type="contactType[data.type] ?? 'text'" :autocomplete="contactType[data.type] ?? null" :label="f.label" :help="f.hints[data.type] ? `For example: ${f.hints[data.type]}` : null" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
        <Field v-else v-model="data[f.name]" :type="inputType(f.type)" :label="f.label" :required="f.required" :maxlength="f.max" :error="err(f.name)" />
    </template>
</template>
