<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
defineProps({ groups: Object });
</script>

<template>
    <AdminLayout title="E-mails">
        <p class="mb-4 max-w-reading text-sm text-ink-muted">Change the subject and the words around each message, for example a greeting or a closing line. The message itself and its button always stay. Two e-mails are not listed: the one that confirms a new address and the one that resets a password.</p>
        <section v-for="(types, group) in groups" :key="group" class="card mb-6">
            <h2 class="text-lg font-semibold">{{ group }}</h2>
            <ul class="mt-2 divide-y divide-line">
                <li v-for="t in types" :key="t.type" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 py-3 text-sm last:pb-0">
                    <div><p class="font-medium">{{ t.label }}</p><p class="text-ink-muted">{{ t.changed ? `Changed on ${t.changed}` : 'Built-in text' }}</p></div>
                    <Link :href="`/admin/emails/${t.type}`" class="underline">Edit<span class="sr-only"> {{ t.label }}</span></Link>
                </li>
            </ul>
        </section>
    </AdminLayout>
</template>
