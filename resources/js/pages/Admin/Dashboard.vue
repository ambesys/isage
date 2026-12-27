<script setup>
import AdminLayout from '../../layouts/AdminLayout.vue';
defineProps({ stats: Object, byRoleGroup: Object, recentAudit: Array, server: Array });
const labels = {
    members_total: 'Accounts', members_active: 'Active members', members_unverified: 'E-mail not verified', members_suspended: 'Suspended',
    registrations_7d: 'New in last 7 days', organizations_active: 'Active organizations', claims_pending: 'Organization requests pending', publication_reports: 'Publication reports open', collaborations_pending: 'Collaboration requests to check', moderation_open: 'Reported members and appeals', support_open: 'Open contact messages',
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
