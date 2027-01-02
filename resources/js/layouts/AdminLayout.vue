<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import FlashMessages from '../components/FlashMessages.vue';
import SlimFooter from '../components/SlimFooter.vue';
import TopBar from '../components/TopBar.vue';

defineProps({ title: { type: String, required: true } });
const page = usePage();
const perms = computed(() => page.props.auth?.permissions ?? []);
const can = (p) => perms.value.includes('*') || perms.value.includes(p);

const nav = computed(() => [
    { label: 'Dashboard', href: '/admin', show: true },
    { label: 'Statistics', href: '/admin/statistics', show: can('reports.view') },
    { label: 'Contact messages', href: '/admin/messages', show: can('support.tickets') },
    { label: 'Members', href: '/admin/members', show: can('members.view') },
    { label: 'Leads', href: '/admin/leads', show: can('leads.manage') },
    { label: 'Verification', href: '/admin/verification', show: can('verification.view_queue') },
    { label: 'Name changes', href: '/admin/name-changes', show: can('verification.decide_individual') },
    { label: 'Collaboration requests', href: '/admin/collaborations', show: can('moderation.view_reports') },
    { label: 'Reported members', href: '/admin/moderation', show: can('moderation.view_reports') },
    { label: 'Organizations', href: '/admin/organizations', show: can('organizations.manage') },
    { label: 'Supporters', href: '/admin/supporters', show: can('memberships.manage_lifecycle') },
    { label: 'Publications', href: '/admin/publications', show: can('publications.resolve_corrections') },
    { label: 'Certificate templates', href: '/admin/certificate-templates', show: can('memberships.configure') },
    { label: 'Search engines', href: '/admin/seo', show: can('seo.manage') },
    { label: 'Blog', href: '/admin/blog', show: can('settings.general') },
    { label: 'Pages', href: '/admin/pages', show: can('settings.general') },
    { label: 'E-mails', href: '/admin/emails', show: can('settings.general') },
    { label: 'Settings & branding', href: '/admin/settings', show: can('settings.general') },
    { label: 'Audit log', href: '/admin/audit', show: can('audit.view') },
].filter((i) => i.show));
// Whole path segments only: /admin/memberships must not also match /admin/members.
const path = computed(() => page.url.split(/[?#]/)[0]);
const isActive = (href) => path.value === href || (href !== '/admin' && path.value.startsWith(`${href}/`));
</script>

<template>
    <Head :title="`${title} · Admin`" />
    <div class="flex min-h-screen flex-col bg-paper-alt">
        <TopBar admin />
        <div class="container-page grid w-full grow grid-cols-1 content-start gap-8 py-8 md:grid-cols-[13rem_1fr]">
            <nav aria-label="Administration" class="min-w-0 md:sticky md:top-24 md:self-start">
                <ul class="relative flex gap-1 overflow-x-auto md:flex-col">
                    <li v-for="item in nav" :key="item.href">
                        <Link :href="item.href" class="block whitespace-nowrap rounded-md px-3 py-2 text-sm"
                            :class="isActive(item.href) ? 'bg-paper font-semibold shadow-[var(--shadow-card)]' : 'text-ink-muted hover:bg-paper'">{{ item.label }}</Link>
                    </li>
                </ul>
            </nav>
            <main id="main" class="min-w-0">
                <h1 class="mb-6 text-3xl font-semibold">{{ title }}</h1>
                <FlashMessages />
                <slot />
            </main>
        </div>
        <SlimFooter class="pb-20 lg:pb-0" />
    </div>
</template>
