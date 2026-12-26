<script setup>
import { computed } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../layouts/AdminLayout.vue';
import Field from '../../components/Field.vue';
import Pagination from '../../components/Pagination.vue';

const props = defineProps({ status: Object, sitemap: Object, check: Object, missing: Object, redirects: Object, former: Array, can: Object });
const form = useForm({ from: '', to: '' });
const REASONS = {
    test: 'test account', hidden: 'profile is not public', new: 'account is less than 7 days old', membership: 'membership is not active', headline: 'no headline', country: 'no country',
    role: 'no public role', topics: 'no public subject or interest', work_or_bio: 'no public workplace, and the bio is short', unverified: 'claimed, but not verified yet', unclaimed: 'nobody has claimed the page',
    member_choice: 'a member shown on the page does not allow search engines',
};
const TYPES = { profiles: 'Member profiles', organizations: 'Organizations', publications: 'Publications', pages: 'Other pages', journals: 'Journals', publishers: 'Publishers' };
const why = computed(() => (props.status.production ? 'Search engines are switched off in the settings.' : 'Only the live site can be listed. This is a test site.'));
const run = (task) => router.post(`/admin/seo/run/${task}`, {}, { preserveScroll: true });
const add = () => form.post('/admin/seo/redirects', { preserveScroll: true, onSuccess: () => form.reset() });
const remove = (url) => router.delete(url, { preserveScroll: true });
function redirect(path) {
    form.from = path;
    document.getElementById('add-redirect').scrollIntoView();
    document.querySelectorAll('#add-redirect form input')[1]?.focus();
}
const short = (url) => url.replace(/^https?:\/\/[^/]+/, '');
</script>

<template>
    <AdminLayout title="Search engines">
        <div class="grid items-start gap-6 lg:grid-cols-2">
            <section class="card text-sm">
                <h2 class="text-xl font-semibold">Status</h2>
                <p class="mt-3 font-semibold" :class="status.open ? 'text-ok' : 'text-warn'">{{ status.open ? 'Search engines may list this site.' : 'This site is hidden from search engines.' }}</p>
                <p v-if="!status.open" class="mt-1 text-ink-muted">{{ why }}</p>
                <p class="mt-3">AI assistants may read listed pages: <strong>{{ status.ai_answers ? 'yes' : 'no' }}</strong><br />AI companies may train on them: <strong>{{ status.ai_training ? 'yes' : 'no' }}</strong></p>
                <p class="mt-3"><Link href="/admin/settings" class="text-brand underline">Change in settings</Link></p>
            </section>
            <section class="card text-sm">
                <h2 class="text-xl font-semibold">Sitemaps</h2>
                <p v-if="sitemap.built" class="mt-3">Written {{ sitemap.built }}. <a :href="sitemap.url" class="text-brand underline">Open</a></p>
                <p v-else class="mt-3 text-ink-muted">There are none{{ status.open ? ' yet' : ' while the site is hidden' }}.</p>
                <p v-if="sitemap.late" class="mt-2 font-semibold text-bad" role="status">They should be written every hour. Check that the scheduled jobs are running.</p>
                <dl v-if="sitemap.built" class="mt-3 divide-y divide-line"><div v-for="(n, type) in sitemap.counts" :key="type" class="flex justify-between gap-4 py-1.5"><dt>{{ TYPES[type] ?? type }}</dt><dd>{{ n.toLocaleString('en') }}</dd></div></dl>
                <button v-if="can.run && status.open" type="button" class="btn-secondary mt-4" @click="run('sitemaps')">Write them now</button>
            </section>
        </div>

        <section class="card mt-6 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-xl font-semibold">Pages</h2>
                <button v-if="can.run" type="button" class="btn-secondary" @click="run('check')">Check now</button>
            </div>
            <p v-if="!check" class="mt-3 text-ink-muted">Not checked yet. The check runs every night.</p>
            <template v-else>
                <p class="mt-1 text-ink-muted">Checked {{ check.checked }}. Test data and members who did not allow search engines are not counted.</p>
                <div class="mt-4 grid gap-6 md:grid-cols-3">
                    <div v-for="(n, type) in check.listed" :key="type">
                        <h3 class="font-sans font-semibold">{{ TYPES[type] }}</h3>
                        <p class="mt-1"><strong class="text-lg">{{ n.toLocaleString('en') }}</strong> may be listed</p>
                        <ul class="mt-2 space-y-1 text-ink-muted"><li v-for="(count, reason) in check.left_out[type]" :key="reason">{{ count.toLocaleString('en') }} left out: {{ REASONS[reason] ?? reason }}</li></ul>
                    </div>
                </div>
                <p v-if="Object.keys(check.left_out.profiles).length" class="mt-3 text-xs text-ink-subtle">One profile can have several reasons.</p>
                <p v-if="!check.same_title.total && !check.same_description.total && !check.no_description.total" class="mt-6 font-semibold text-ok">No problems with titles or descriptions.</p>
                <details v-for="p in [['same_title', 'Same title on several pages'], ['same_description', 'Same description on several pages']].filter(([k]) => check[k].total)" :key="p[0]" class="mt-4 border-t border-line pt-4">
                    <summary class="cursor-pointer font-semibold">{{ p[1] }}: {{ check[p[0]].total }}</summary>
                    <ul class="mt-3 space-y-3"><li v-for="(urls, i) in check[p[0]].examples" :key="i" class="break-words"><template v-for="(u, j) in urls" :key="u"><br v-if="j" /><a :href="u" class="text-brand underline">{{ short(u) }}</a></template></li></ul>
                </details>
                <details v-if="check.no_description.total" class="mt-4 border-t border-line pt-4">
                    <summary class="cursor-pointer font-semibold">Organizations without a description: {{ check.no_description.total }}</summary>
                    <ul class="mt-3 space-y-1"><li v-for="u in check.no_description.examples" :key="u" class="break-words"><a :href="u" class="text-brand underline">{{ short(u) }}</a></li></ul>
                </details>
            </template>
        </section>

        <section class="card mt-6 text-sm">
            <h2 class="text-xl font-semibold">Addresses without a page</h2>
            <p class="mt-1 max-w-reading text-ink-muted">Someone followed a link to these. Repair the link if it is on our own page, or redirect the address. Missing member profiles are never listed here, because they can be private.</p>
            <ul v-if="missing.data.length" class="mt-3 divide-y divide-line">
                <li v-for="m in missing.data" :key="m.ulid" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0 break-words"><p class="break-all font-semibold">{{ m.path }}</p>
                        <p class="text-ink-muted">{{ [m.own && `${m.own} from our pages`, m.search && `${m.search} from search engines`, m.others && `${m.others} from other sites`].filter(Boolean).join(' · ') }} · last {{ m.last }}</p>
                        <p v-if="m.linked_on" class="text-bad">Broken link on <a :href="m.linked_on" class="underline">{{ m.linked_on }}</a></p></div>
                    <div class="flex gap-2"><button type="button" class="btn-secondary" :aria-label="`Redirect ${m.path}`" @click="redirect(m.path)">Redirect…</button><button type="button" class="btn-secondary" :aria-label="`Ignore ${m.path}`" @click="remove(`/admin/seo/missing/${m.ulid}`)">Ignore</button></div>
                </li>
            </ul>
            <p v-else class="mt-3">None.</p>
            <Pagination :links="missing.links" />
        </section>

        <section id="add-redirect" class="card mt-6 scroll-mt-24 text-sm">
            <h2 class="text-xl font-semibold">Redirects</h2>
            <p class="mt-1 max-w-reading text-ink-muted">Pages that get a new address or are merged redirect by themselves. Add one here only for other addresses.</p>
            <form class="mt-4 grid items-start gap-4 sm:grid-cols-[1fr_1fr_auto]" @submit.prevent="add">
                <Field v-model="form.from" label="Old address" :error="form.errors.from" required />
                <Field v-model="form.to" label="Goes to" :error="form.errors.to" required />
                <button class="btn-primary sm:mt-7" :disabled="form.processing">Add</button>
            </form>
            <ul v-if="redirects.data.length" class="mt-4 divide-y divide-line border-t border-line">
                <li v-for="r in redirects.data" :key="r.ulid" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0 break-words"><p class="break-all"><strong>{{ r.from }}</strong> → <a :href="r.to" class="text-brand underline">{{ r.to }}</a></p><p class="text-ink-muted">Used {{ r.hits.toLocaleString('en') }} times</p>
                        <p v-if="r.broken" class="font-semibold text-bad">Broken: visitors find no page there.</p><p v-if="r.unused" class="text-warn">Not in use: the old address has a page again.</p></div>
                    <button type="button" class="btn-secondary" :aria-label="`Remove the redirect from ${r.from}`" @click="remove(`/admin/seo/redirects/${r.ulid}`)">Remove</button>
                </li>
            </ul>
            <Pagination :links="redirects.links" />
            <details v-if="former.length" class="mt-4 border-t border-line pt-4"><summary class="cursor-pointer font-semibold">Former organization addresses that lead nowhere: {{ former.length }}{{ former.length === 20 ? ' or more' : '' }}</summary><p class="mt-2 text-ink-muted">The organization's page is not public now.</p><ul class="mt-2"><li v-for="f in former" :key="f" class="break-all">{{ f }}</li></ul></details>
        </section>
    </AdminLayout>
</template>
