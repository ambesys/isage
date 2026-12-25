<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import SettingsMenu from '../../../components/SettingsMenu.vue';

const props = defineProps({ preferences: Array });
const form = useForm({
    preferences: Object.fromEntries(props.preferences.map((p) => [p.type, { mail: p.mail, in_app: p.in_app }])),
});
const groups = computed(() => {
    const out = {};
    for (const p of props.preferences) (out[p.group] ??= []).push(p);
    return out;
});
</script>

<template>
    <AppLayout title="Notification settings">
        <form class="card space-y-6" @submit.prevent="form.put('/app/settings/notifications', { preserveScroll: true })">
            <p class="text-sm text-ink-muted">Choose how we tell you about each kind of event. Security, account-status and data-request messages are always sent.</p>
            <fieldset v-for="(items, group) in groups" :key="group">
                <legend class="text-lg font-semibold">{{ group }}</legend>
                <table class="mt-2 w-full text-sm">
                    <thead class="text-left text-ink-subtle"><tr><th class="py-2">Event</th><th class="w-20 text-center">E-mail</th><th class="w-20 text-center">In app</th></tr></thead>
                    <tbody class="divide-y divide-line">
                        <tr v-for="p in items" :key="p.type">
                            <td class="py-2">{{ p.label }}<span v-if="p.required" class="ml-1 text-xs text-ink-subtle">(always on)</span></td>
                            <td class="text-center"><input v-model="form.preferences[p.type].mail" type="checkbox" :disabled="p.required" :aria-label="`E-mail: ${p.label}`" /></td>
                            <td class="text-center"><input v-model="form.preferences[p.type].in_app" type="checkbox" :disabled="p.required" :aria-label="`In app: ${p.label}`" /></td>
                        </tr>
                    </tbody>
                </table>
            </fieldset>
            <button class="btn-primary" :disabled="form.processing">Save</button>
        </form>
        <template #aside>
            <SettingsMenu />
        </template>
    </AppLayout>
</template>
