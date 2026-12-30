<script setup>
import { useForm } from '@inertiajs/vue3';
import { useProfileTarget } from '../../profileTarget.js';
import { send, useUnsaved } from '../../unsaved';

const props = defineProps({ roles: { type: Object, required: true } });
const roleForm = useForm({ roles: [...props.roles.selected], primary: props.roles.primary });
const target = useProfileTarget();
const save = () => send(target.withReason(roleForm), 'put', `${target.base}/roles`);
useUnsaved(() => roleForm.isDirty && !roleForm.processing, save);
</script>

<template>
    <form class="form-card" @submit.prevent="save">
        <h2 id="h-roles" class="scroll-mt-24 text-xl font-semibold">Academic roles</h2>
        <p class="mt-1 text-sm text-ink-muted">Select all roles that apply, and mark your primary role.</p>
        <p v-if="roleForm.errors.roles || roleForm.errors.primary" class="mt-2 text-sm text-bad">{{ roleForm.errors.roles || roleForm.errors.primary }}</p>
        <div class="mt-4 grid gap-6 sm:grid-cols-2">
            <div v-for="g in roles.groups" :key="g.group">
                <p class="eyebrow">{{ g.label }}</p>
                <ul class="mt-2 space-y-1 text-sm">
                    <li v-for="r in g.roles" :key="r.code" class="flex items-center justify-between gap-2">
                        <label class="flex items-center gap-2"><input v-model="roleForm.roles" type="checkbox" :value="r.code" /> {{ r.name }}</label>
                        <label class="flex items-center gap-1 text-xs text-ink-subtle"><input v-model="roleForm.primary" type="radio" :value="r.code" :disabled="!roleForm.roles.includes(r.code)" /> primary</label>
                    </li>
                </ul>
            </div>
        </div>
        <button class="btn-primary mt-5" :disabled="roleForm.processing">Save roles</button>
    </form>
</template>
