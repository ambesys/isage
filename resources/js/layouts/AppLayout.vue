<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import FlashMessages from '../components/FlashMessages.vue';
import Announcement from '../components/Announcement.vue';
import SlimFooter from '../components/SlimFooter.vue';
import TopBar from '../components/TopBar.vue';

// heading: when the title in the browser tab says more than the heading on the page
defineProps({ title: { type: String, required: true }, heading: { type: String, default: null }, subtitle: { type: String, default: null } });
const page = usePage();
const auth = computed(() => page.props.auth);
const brandName = computed(() => page.props.platform.settings.brand.name);
</script>

<template>
    <Head :title="`${title} · ${brandName}`" />
    <div class="flex min-h-screen flex-col bg-paper-alt">
        <TopBar />
        <Announcement />
        <div v-if="auth && auth.pending_deletion" role="alert" class="border-b border-warn bg-paper">
            <p class="container-page py-3 text-sm text-warn">Your account is scheduled for deletion. You can still cancel this on the <a href="/app/settings/data" class="underline">Your data</a> page.</p>
        </div>
        <div v-else-if="auth && !auth.active" role="alert" class="border-b border-bad bg-paper">
            <p class="container-page py-3 text-sm text-bad">Your account is restricted. You can view your information but cannot make changes. <a href="/app/settings/account/decisions" class="underline">See why, and how to appeal</a>.</p>
        </div>
        <main id="main" class="container-page w-full grow py-8 pb-12">
            <slot name="trail" />
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0"><h1 class="text-3xl font-semibold break-words">{{ heading ?? title }}</h1><p v-if="subtitle" class="mt-1 text-sm text-ink-muted">{{ subtitle }}</p></div>
                <slot name="actions" />
            </div>
            <slot name="tabs" />
            <FlashMessages />
            <!-- side: a list of parts, on the left. Phones get tabs instead. -->
            <div v-if="$slots.side" class="page-in grid grid-cols-1 items-start gap-6 lg:grid-cols-[17rem_minmax(0,1fr)]">
                <div class="hidden space-y-5 lg:sticky lg:top-22 lg:block"><slot name="side" /></div>
                <div class="min-w-0"><slot /></div>
            </div>
            <div v-else-if="$slots.aside" class="page-in grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <div class="min-w-0"><slot /></div>
                <aside class="min-w-0 space-y-5 lg:sticky lg:top-22"><slot name="aside" /></aside>
            </div>
            <div v-else class="page-in"><slot /></div>
        </main>
        <!-- Room below for the tab bar on phones. -->
        <SlimFooter class="pb-20 lg:pb-0" />
    </div>
</template>
