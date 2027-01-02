<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';

const props = defineProps({ groups: Object, since: String, registrations: Array, funnel: Object, returning: Object, canExport: Boolean });
const max = computed(() => Math.max(...props.registrations.map((w) => w.total)));
const total = computed(() => props.registrations.reduce((sum, w) => sum + w.total, 0));
const active = ref(null);
const steps = { accounts: 'Created an account', confirmed: 'Confirmed their e-mail', started: 'Started their profile', public: 'Have a public profile' };
const share = (n, of) => (of ? `${Math.round((n / of) * 100)}%` : '');
const sum = (key) => props.funnel.rows.reduce((t, r) => t + r[key], 0);
const invited = computed(() => props.funnel.rows.find((r) => r.source === 'invitation'));
const signed = (n) => (n > 0 ? `+${n}` : n < 0 ? `−${-n}` : 'No change');
const height = (n) => (max.value ? `${(n / max.value) * 100}%` : '0%');
</script>

<template>
    <AdminLayout title="Statistics">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-reading text-sm text-ink-muted">Counted now, without test accounts. {{ since ? `Changes are since ${since}.` : 'Changes appear once totals have been kept for 30 days.' }}</p>
            <a v-if="canExport" href="/admin/statistics/export" class="btn-secondary">Download as CSV</a>
        </div>

        <section class="card mb-8" aria-labelledby="h-funnel">
            <div class="flex flex-wrap items-baseline justify-between gap-3">
                <h2 id="h-funnel" class="text-lg font-semibold">From invitation to profile</h2>
                <nav aria-label="Period" class="flex gap-4 text-sm">
                    <Link v-for="d in funnel.choices" :key="d" :href="`/admin/statistics?days=${d}`" preserve-scroll :aria-current="d === funnel.days ? 'page' : undefined" :class="d === funnel.days ? 'font-semibold' : 'text-brand underline'">{{ d }} days</Link>
                </nav>
            </div>
            <p class="mt-1 max-w-reading text-sm text-ink-muted">Accounts created in the last {{ funnel.days }} days. Counted from our own records, so mail scanners and robots that only open pages are not in it.</p>
            <p class="mt-3 text-sm"><strong>{{ funnel.invited.toLocaleString() }}</strong> people got an invitation e-mail in this time. <strong>{{ invited.accounts.toLocaleString() }}</strong> invited people created an account.</p>
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[560px] text-sm">
                    <thead><tr class="border-b border-line text-left"><th scope="col" class="py-2 pr-4">Step</th><th v-for="r in funnel.rows" :key="r.source" scope="col" class="py-2 pr-4 text-right">{{ r.label }}</th><th scope="col" class="py-2 text-right">All</th></tr></thead>
                    <tbody>
                        <tr v-for="(label, key) in steps" :key="key" class="border-b border-line">
                            <th scope="row" class="py-2 pr-4 text-left font-medium">{{ label }}</th>
                            <td v-for="r in funnel.rows" :key="r.source" class="py-2 pr-4 text-right tabular-nums">{{ r[key].toLocaleString() }} <span v-if="key !== 'accounts'" class="inline-block w-10 text-xs text-ink-subtle">{{ share(r[key], r.accounts) }}</span></td>
                            <td class="py-2 text-right font-semibold tabular-nums">{{ sum(key).toLocaleString() }} <span v-if="key !== 'accounts'" class="inline-block w-10 text-xs font-normal text-ink-subtle">{{ share(sum(key), sum('accounts')) }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="mt-3 text-xs text-ink-subtle">Percentages are of the accounts created. Deleted and test accounts are not counted.</p>
        </section>

        <section class="card" aria-labelledby="h-new">
            <h2 id="h-new" class="text-lg font-semibold">New accounts by week</h2>
            <p class="text-sm text-ink-muted">{{ total }} in the last {{ registrations.length }} weeks. Each week starts on Monday; the last one is not over yet. Deleted accounts are not counted.</p>
            <template v-if="total">
                <div class="mt-8 flex h-40 items-end gap-0.5 border-b border-line" aria-hidden="true">
                    <div v-for="(w, i) in registrations" :key="i" class="relative flex h-full flex-1 items-end justify-center" @mouseenter="active = i" @mouseleave="active = null">
                        <div class="w-full max-w-6 rounded-t bg-brand" :class="{ 'opacity-60': active !== null && active !== i }" :style="{ height: height(w.total) }"></div>
                        <span v-if="active === i || (active === null && w.total === max)" class="absolute z-10 whitespace-nowrap rounded bg-paper px-1 text-xs text-ink" :style="{ bottom: `calc(${height(w.total)} + 2px)` }">{{ w.total }}</span>
                    </div>
                </div>
                <div class="mt-1 flex gap-0.5 text-xs text-ink-subtle" aria-hidden="true">
                    <span v-for="(w, i) in registrations" :key="i" class="min-w-0 flex-1 whitespace-nowrap text-center" :class="{ 'invisible sm:visible': i % 4 !== 0 }">{{ w.week }}</span>
                </div>
                <details class="mt-4 text-sm">
                    <summary class="cursor-pointer font-medium text-brand">Show as a table</summary>
                    <table class="mt-2 w-full max-w-sm">
                        <thead><tr class="border-b border-line text-left"><th scope="col" class="py-1">Week from</th><th scope="col" class="py-1 text-right">New accounts</th></tr></thead>
                        <tbody><tr v-for="(w, i) in registrations" :key="i" class="border-b border-line"><td class="py-1">{{ w.week }}</td><td class="py-1 text-right tabular-nums">{{ w.total }}</td></tr></tbody>
                    </table>
                </details>
            </template>
        </section>

        <section v-for="(items, group) in groups" :key="group" class="mt-8">
            <h2 class="text-lg font-semibold">{{ group }}</h2>
            <dl class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="m in items" :key="m.metric" class="card">
                    <dt class="text-sm text-ink-muted">{{ m.label }}</dt>
                    <dd class="mt-1 font-serif text-3xl font-semibold">{{ m.value }}</dd>
                    <dd v-if="m.change !== null" class="mt-1 text-xs text-ink-subtle">{{ signed(m.change) }}</dd>
                </div>
                <div v-if="group === 'Members'" class="card">
                    <dt class="text-sm text-ink-muted">Came back after joining</dt>
                    <dd class="mt-1 font-serif text-3xl font-semibold">{{ returning.joined ? `${returning.returned} of ${returning.joined}` : '–' }}</dd>
                    <dd class="mt-1 text-xs text-ink-subtle">{{ returning.joined ? 'Joined 30 to 120 days ago and signed in during the last 30 days.' : 'Nobody joined 30 to 120 days ago.' }}</dd>
                </div>
            </dl>
        </section>
    </AdminLayout>
</template>
