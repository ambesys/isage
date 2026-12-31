<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import Avatar from '../../components/Avatar.vue';
import NavIcon from '../../components/NavIcon.vue';
defineProps({ attention: Array, limits: Object, canSetLimits: Boolean, launch: Object, stats: Object, byRoleGroup: Object, newMembers: Array, recentAudit: Array, server: Array });
const days = (n) => `${n} ${n === 1 ? 'day' : 'days'}`;
const labels = {
    members_total: 'Accounts', members_active: 'Active members', members_unverified: 'E-mail not verified', members_suspended: 'Suspended',
    registrations_7d: 'New in last 7 days', organizations_active: 'Active organizations',
};
</script>

<template>
    <AdminLayout title="Dashboard">
        <section v-if="attention" class="card mb-6" aria-labelledby="attention-title">
            <h2 id="attention-title" class="text-xl font-semibold">Needs attention</h2>
            <template v-if="attention.length">
                <ul class="mt-3 divide-y divide-line">
                    <li v-for="i in attention" :key="i.key" class="flex items-center gap-4 py-3">
                        <span v-if="i.count !== null" class="min-w-8 font-serif text-3xl font-semibold" :class="i.urgent || i.late ? 'text-bad' : 'text-brand'">{{ i.count }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold break-words">{{ i.label }}</p>
                            <p class="text-sm text-ink-muted">
                                <strong v-if="i.count === null" class="text-bad">Server problem. </strong>
                                <strong v-else-if="i.urgent" class="text-bad">{{ i.urgent }} urgent. </strong>
                                <strong v-if="i.late" class="text-bad">{{ i.late }} late. </strong>
                                <template v-if="i.since">Oldest: {{ i.since }}</template>{{ i.note }}
                            </p>
                        </div>
                        <component :is="i.url.startsWith('#') ? 'a' : Link" :href="i.url" class="btn-secondary shrink-0">Open<span class="sr-only"> {{ i.label }}</span></component>
                    </li>
                </ul>
                <p class="mt-2 border-t border-line pt-3 text-xs text-ink-subtle">Late after: urgent reports {{ limits.urgent_report_hours }} h, other reports {{ days(limits.report_days) }}, appeals {{ days(limits.appeal_days) }}, verification {{ days(limits.verification_days) }}, everything else {{ days(limits.other_days) }}. <Link v-if="canSetLimits" href="/admin/settings#attention" class="underline">Change<span class="sr-only"> when work counts as late</span></Link></p>
            </template>
            <p v-else class="mt-2 flex items-center gap-2 text-sm text-ink-muted"><NavIcon name="circle-check" class="size-5 text-ok" />Nothing is waiting for you.</p>
        </section>
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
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
                    <h3 class="mt-6 font-semibold">Soon after launch</h3>
                    <ul class="mt-2 list-disc space-y-1 pl-5"><li v-for="a in launch.after" :key="a">{{ a }}</li></ul>
                </div>
            </div>
        </section>
        <section v-if="newMembers" class="card mt-6" aria-labelledby="new-title">
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h2 id="new-title" class="text-lg font-semibold">New members</h2>
                <Link href="/admin/members" class="text-sm text-brand underline">All members</Link>
            </div>
            <ul class="mt-2 grid gap-x-8 text-sm lg:grid-cols-2">
                <li v-for="m in newMembers" :key="m.ulid" class="flex items-center gap-3 border-b border-line py-3">
                    <Avatar :name="m.name" :src="m.photo" />
                    <div class="min-w-0 flex-1 break-words">
                        <Link :href="`/admin/members/${m.ulid}`" class="font-semibold text-brand underline">{{ m.name }}</Link>
                        <p class="text-ink-muted">{{ [m.role, m.country].filter(Boolean).join(' · ') || 'No role or country yet' }}</p>
                    </div>
                    <p class="shrink-0 text-right text-xs text-ink-subtle">{{ m.joined }}<span v-if="!m.verified" class="block text-warn">E-mail not verified</span></p>
                </li>
            </ul>
            <p v-if="!newMembers.length" class="text-sm text-ink-muted">No members yet.</p>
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
