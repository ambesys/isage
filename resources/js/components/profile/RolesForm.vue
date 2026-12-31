<script setup>
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useProfileTarget } from '../../profileTarget.js';
import { send, useUnsaved } from '../../unsaved';

const props = defineProps({ roles: { type: Object, required: true } });
const roleForm = useForm({ roles: [...props.roles.selected], primary: props.roles.primary });
// The main role is always one of the roles. A new main role takes the place of the old one.
watch(() => roleForm.primary, (now, before) => { roleForm.roles = [...roleForm.roles.filter((r) => r !== before && r !== now), now]; });
const target = useProfileTarget();
const save = () => send(target.withReason(roleForm), 'put', `${target.base}/roles`);
useUnsaved(() => roleForm.isDirty && !roleForm.processing, save);
</script>

<template>
    <form class="form-card" @submit.prevent="save">
        <h2 id="h-roles" class="scroll-mt-24 text-xl font-semibold">Your role</h2>
        <p v-if="roleForm.errors.roles || roleForm.errors.primary" class="mt-2 text-sm text-bad">{{ roleForm.errors.roles || roleForm.errors.primary }}</p>
        <label for="main-role" class="mt-3 block text-sm font-medium">What describes you best?</label>
        <select id="main-role" v-model="roleForm.primary" class="mt-1 block w-full rounded-md border border-line bg-paper px-3 py-2 text-sm">
            <optgroup v-for="g in roles.groups" :key="g.group" :label="g.label"><option v-for="r in g.roles" :key="r.code" :value="r.code">{{ r.name }}</option></optgroup>
        </select>
        <details class="mt-4 text-sm" :open="roles.selected.length > 1">
            <summary class="cursor-pointer font-medium text-brand">Other roles (optional)</summary>
            <div class="mt-3 grid gap-5 sm:grid-cols-2">
                <div v-for="g in roles.groups" :key="g.group">
                    <p class="eyebrow">{{ g.label }}</p>
                    <ul class="mt-2 space-y-1.5">
                        <li v-for="r in g.roles.filter((r) => r.code !== roleForm.primary)" :key="r.code"><label class="flex items-center gap-2"><input v-model="roleForm.roles" type="checkbox" :value="r.code" /> {{ r.name }}</label></li>
                    </ul>
                </div>
            </div>
        </details>
        <button class="btn-primary mt-5" :disabled="roleForm.processing">Save</button>
    </form>
</template>
