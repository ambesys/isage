<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
defineProps({ launch: Object, stats: Object, byRoleGroup: Object, recentAudit: Array, server: Array });
const labels = {
    members_total: 'Accounts', members_active: 'Active members', members_unverified: 'E-mail not verified', members_suspended: 'Suspended',
    registrations_7d: 'New in last 7 days', organizations_active: 'Active organizations', claims_pending: 'Organization requests pending', name_changes: 'Name changes to check', publication_reports: 'Publication reports open', collaborations_pending: 'Collaboration requests to check', moderation_open: 'Reported members and appeals', support_open: 'Open contact messages',
};
</script>

<template>
    <AdminLayout title="Dashboard">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div v-for="(label, key) in labels" :key="key" class="card">
                <dt class="eyebrow">{{ label }}</dt>
                <dd class="mt-1 font-serif text-3xl font-semibold">{{ stats[key] }}</dd>
            </div>
        </dl>
        <section v-if="launch" class="card mt-6" aria-labelledby="launch-title">
            <h2 id="launch-title" class="text-lg font-semibold">Before launch</h2>
            <p class="mt-1 text-sm text-ink-muted">{{ launch.checks.filter((c) => c.ok).length }} of {{ launch.checks.length }} ready. This list disappears when search engines may show the site.</p>
            <div class="mt-4 grid gap-8 text-sm lg:grid-cols-2">
                <ul class="space-y-3">
                    <li v-for="c in launch.checks" :key="c.label">
                        <p class="font-semibold"><span :class="c.ok ? 'text-ok' : 'text-warn'">{{ c.ok ? 'Ready' : 'Missing' }}:</span> {{ c.label }}</p>
                        <p v-if="!c.ok" class="text-ink-muted">{{ c.todo }} <Link v-if="c.url" :href="c.url" class="text-brand underline">Open<span class="sr-only"> {{ c.label }}</span></Link></p>
                    </li>
                </ul>
                <div>
                    <h3 class="font-semibold">Only you can confirm</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5"><li v-for="o in launch.owner" :key="o">{{ o }}</li></ul>
                    <h3 class="mt-6 font-semibold">Switch on last</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5"><li v-for="s in launch.switches" :key="s.label">{{ s.label }}: {{ s.on ? 'on' : 'off' }}</li></ul>
                </div>
            </div>
        </section>
        <section v-if="server" class="card mt-6" aria-labelledby="server-title">
            <h2 id="server-title" class="text-lg font-semibold">Server</h2>
            <dl class="mt-3 grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                <div v-for="c in server" :key="c.key">
                    <dt class="text-ink-muted">{{ c.label }}</dt>
                    <dd class="font-semibold"><span v-if="!c.ok" class="text-bad">Needs attention: </span>{{ c.value }}</dd>
                    <dd v-if="c.advice" class="mt-1 text-ink-muted">{{ c.advice }}</dd>
                </div>
            </dl>
        </section>
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="card">
                <h2 class="text-lg font-semibold">Members by primary role group</h2>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="(count, group) in byRoleGroup" :key="group" class="flex justify-between"><span class="capitalize">{{ group }}</span><span>{{ count }}</span></li>
                    <li v-if="!Object.keys(byRoleGroup).length" class="text-ink-muted">No members yet.</li>
                </ul>
            </section>
            <section class="card">
                <h2 class="text-lg font-semibold">Recent activity</h2>
                <ul class="mt-3 space-y-1 text-sm">
                    <li v-for="(a, i) in recentAudit" :key="i" class="flex flex-wrap justify-between gap-x-3"><span class="min-w-0 break-all font-mono">{{ a.action }}</span><span class="text-ink-subtle">{{ a.at }}</span></li>
                </ul>
            </section>
        </div>
    </AdminLayout>
</template>
