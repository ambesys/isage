<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import DirectoryLink from '../../components/DirectoryLink.vue';
import NavIcon from '../../components/NavIcon.vue';
import ProgressBar from '../../components/ProgressBar.vue';

const props = defineProps({
    name: String, card: Object, score: Number, checklist: Array, unverifiedItem: String, activity: Array, views: Object, publicUrl: String, profileVisibility: String,
    twoFactorEnabled: Boolean, isStaff: Boolean, accountActive: Boolean, profileHidden: Boolean,
});
const page = usePage();
const open = computed(() => props.checklist.filter((item) => !item.done));
const done = computed(() => props.checklist.filter((item) => item.done));
const isOpen = (list) => !(page.props.closedDirectories ?? []).includes(list);
const initials = computed(() => props.card.name.split(' ').filter(Boolean).map((n) => [...n][0]).filter((_, i, a) => i === 0 || i === a.length - 1).join('').toUpperCase());
</script>

<template>
    <AppLayout :title="`Welcome, ${name}`">
        <div v-if="isStaff && !twoFactorEnabled" class="mb-6 rounded-md border-l-4 border-warn bg-paper px-4 py-3 text-sm text-warn">
            Your account has staff access. <a href="/app/settings/account" class="underline">Enable two-factor authentication</a> to use the admin area.
        </div>
        <div v-if="profileHidden" class="mb-6 rounded-md border-l-4 border-bad bg-paper px-4 py-3 text-sm text-bad">
            Our staff hid your profile. Only you can see it. <Link href="/app/settings/account/decisions" class="underline">See why, and how to appeal</Link>
        </div>
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] lg:grid-rows-[auto_1fr] xl:grid-rows-none xl:grid-cols-[17.5rem_minmax(0,1fr)_19rem]">
            <section class="card p-5 text-center lg:order-2 xl:order-none" aria-labelledby="me">
                <img v-if="card.photo_url" :src="card.photo_url" alt="" class="mx-auto size-19 rounded-full object-cover" />
                <span v-else aria-hidden="true" class="mx-auto flex size-19 items-center justify-center rounded-full bg-brand font-serif text-2xl font-semibold text-white">{{ initials }}</span>
                <h2 id="me" class="mt-3 text-xl font-semibold break-words">{{ card.name }}</h2>
                <p v-if="card.headline" class="mt-1 text-sm break-words text-ink-muted">{{ card.headline }}</p>
                <div v-if="page.props.memberId" class="seal-frame mt-4 px-3 py-4">
                    <p class="eyebrow normal-case">{{ page.props.platform.settings.brand.short_name }} ID</p>
                    <p class="mt-0.5 font-mono font-semibold">{{ page.props.memberId }}</p>
                    <Link href="/app/membership" class="text-xs text-brand underline">Certificate</Link>
                </div>
                <div class="mt-4 text-left">
                    <h3 class="eyebrow font-sans">Verifications</h3>
                    <ul class="mt-2 space-y-1.5">
                        <li v-if="card.email_confirmed"><span class="mark-ok"><NavIcon name="check" class="size-3.5 shrink-0" />E-mail</span></li>
                        <li v-for="b in card.badges" :key="b"><span class="mark-ok"><NavIcon name="check" class="size-3.5 shrink-0" />{{ b }}</span></li>
                    </ul>
                    <Link href="/app/profile/verification" class="mt-2 inline-block text-sm text-brand underline">All verifications</Link>
                </div>
                <div class="mt-4 text-left text-sm">
                    <h3 class="eyebrow font-sans">Profile views</h3>
                    <p class="mt-1"><strong>{{ views.total.toLocaleString('en') }}</strong> in the last {{ views.days }} days<template v-if="views.total">: {{ views.members.toLocaleString('en') }} by members, {{ views.visitors.toLocaleString('en') }} by visitors</template>.</p>
                    <p class="mt-0.5 text-xs text-ink-subtle">Only you see this. We do not record who looked.</p>
                </div>
                <a :href="publicUrl" class="btn-secondary mt-4 w-full">View public profile</a>
            </section>

            <div class="min-w-0 space-y-6 lg:order-1 lg:row-span-2 xl:order-none xl:row-span-1">
                <section class="card" aria-labelledby="steps">
                    <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 id="steps" class="text-xl font-semibold">Next steps</h2><p class="text-sm text-ink-subtle">Only you see this · {{ score }}%</p></div>
                    <ProgressBar class="mt-3" :value="score" label="Profile completeness" />
                    <ul v-if="open.length" class="mt-4 divide-y divide-line">
                        <li v-for="item in open" :key="item.key" class="flex min-h-14 items-center gap-3 py-2 text-sm">
                            <span aria-hidden="true" class="size-5 shrink-0 rounded-full border border-ink-subtle"></span>
                            <span class="min-w-0 flex-1 font-semibold">{{ item.label }}</span>
                            <a :href="item.href" class="btn-secondary" :aria-label="item.label">Add</a>
                        </li>
                    </ul>
                    <p v-else class="mt-4 text-sm text-ink-muted">Your profile is complete.</p>
                    <details v-if="done.length" class="mt-3 border-t border-line pt-3 text-sm">
                        <summary class="cursor-pointer text-ink-muted">{{ done.length }} done</summary>
                        <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                            <li v-for="item in done" :key="item.key" class="flex items-center gap-2 text-ink-muted"><NavIcon name="check" class="size-4 shrink-0 text-ok" />{{ item.label }}</li>
                        </ul>
                    </details>
                </section>
                <section class="card" aria-labelledby="activity">
                    <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 id="activity" class="text-xl font-semibold">Your activity</h2><Link v-if="activity.length" href="/app/notifications" class="text-sm text-brand underline">All notifications</Link></div>
                    <ul v-if="activity.length" class="mt-2 divide-y divide-line text-sm">
                        <li v-for="a in activity" :key="a.id" class="py-3 break-words"><p class="font-semibold">{{ a.title }}</p><p class="mt-0.5 max-w-reading text-ink-muted">{{ a.body }}</p><p class="mt-0.5 text-xs text-ink-subtle">{{ a.at }}</p></li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-ink-muted">Nothing yet. News about your membership and verification requests appears here.</p>
                </section>
            </div>

            <section class="card p-5 lg:order-3 xl:order-none" aria-labelledby="suggestions">
                <h2 id="suggestions" class="text-xl font-semibold">Suggestions</h2>
                <ul class="mt-1 divide-y divide-line text-sm">
                    <li v-if="unverifiedItem" class="py-3"><Link href="/app/profile/verification/new" class="font-semibold text-brand underline">Verify an item</Link><p class="mt-0.5 break-words text-ink-muted">"{{ unverifiedItem }}" is still marked as self-reported.</p></li>
                    <li v-if="!twoFactorEnabled" class="py-3"><a href="/app/settings/account" class="font-semibold text-brand underline">Turn on two-factor sign-in</a><p class="mt-0.5 text-ink-muted">Protects your account if someone learns your password.</p></li>
                    <li v-if="isOpen('researchers') || isOpen('educators')" class="py-3"><a :href="isOpen('researchers') ? '/researchers' : '/educators'" class="font-semibold text-brand underline">Find other members</a><p class="mt-0.5 text-ink-muted">Browse <DirectoryLink to="/researchers">researchers</DirectoryLink> and <DirectoryLink to="/educators">educators</DirectoryLink> by subject, institution or country.</p></li>
                    <li v-if="isOpen('experts')" class="py-3"><a href="/experts" class="font-semibold text-brand underline">Find a reviewer or expert</a><p class="mt-0.5 text-ink-muted">Members who are open to requests. You can <Link href="/app/profile/visibility#h-found" class="underline">list yourself</Link> too.</p></li>
                    <li class="py-3"><a href="/app/profile/preview?as=public" class="font-semibold text-brand underline">Preview your profile</a><p class="mt-0.5 text-ink-muted">See it as a visitor does. Visibility: {{ profileVisibility }}.</p></li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
