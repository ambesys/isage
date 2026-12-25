<script setup>
import { Link } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';

defineProps({
    name: String, score: Number, checklist: Array, publicUrl: String, profileVisibility: String,
    twoFactorEnabled: Boolean, isStaff: Boolean, accountActive: Boolean,
});
</script>

<template>
    <AppLayout :title="`Welcome, ${name}`">
        <div v-if="isStaff && !twoFactorEnabled" class="mb-6 rounded-md border-l-4 border-warn bg-paper px-4 py-3 text-sm text-warn">
            Your account has staff access. <a href="/app/settings/security" class="underline">Enable two-factor authentication</a> to use the admin area.
        </div>
        <div class="grid gap-6 lg:grid-cols-3">
            <section class="card lg:col-span-2">
                <div class="flex items-baseline justify-between">
                    <h2 class="text-xl font-semibold">Complete your profile</h2>
                    <span class="font-serif text-2xl font-semibold">{{ score }}%</span>
                </div>
                <div class="mt-3 h-2 rounded-full bg-paper-alt" role="progressbar" :aria-valuenow="score" aria-valuemin="0" aria-valuemax="100">
                    <div class="h-2 rounded-full bg-brand" :style="{ width: `${score}%` }" />
                </div>
                <ul class="mt-5 space-y-2 text-sm">
                    <li v-for="item in checklist" :key="item.key" class="flex items-center gap-2">
                        <span :class="item.done ? 'text-ok' : 'text-ink-subtle'" aria-hidden="true">{{ item.done ? '✓' : '○' }}</span>
                        <span :class="item.done ? 'text-ink-muted line-through' : ''">{{ item.label }}</span>
                    </li>
                </ul>
                <Link href="/app/profile" class="btn-primary mt-6">Edit profile</Link>
            </section>
            <section class="card space-y-4">
                <h2 class="text-xl font-semibold">Your public profile</h2>
                <p class="text-sm text-ink-muted">Visibility: <strong>{{ profileVisibility }}</strong></p>
                <a :href="publicUrl" class="btn-secondary w-full">View public profile</a>
                <a href="/app/profile/preview?as=public" class="btn-secondary w-full">Preview as a visitor</a>
                <p class="text-xs text-ink-subtle">Your {{ $page.props.platform.settings.brand.short_name }} ID and certificate are on the Membership page.</p>
            </section>
        </div>
    </AppLayout>
</template>
