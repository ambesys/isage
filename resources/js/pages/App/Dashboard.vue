<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../../layouts/AppLayout.vue';
import DirectoryLink from '../../components/DirectoryLink.vue';
import InviteColleagues from '../../components/InviteColleagues.vue';
import MemberPass from '../../components/MemberPass.vue';
import NavIcon from '../../components/NavIcon.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import SharePrompt from '../../components/SharePrompt.vue';

const props = defineProps({
    name: String, pass: Object, invitation: Object, score: Number, checklist: Array, unverifiedItem: String, activity: Array,
    twoFactorEnabled: Boolean, isStaff: Boolean, accountActive: Boolean, profileHidden: Boolean,
});
const page = usePage();
const open = computed(() => props.checklist.filter((item) => !item.done));
const done = computed(() => props.checklist.filter((item) => item.done));
// Decided once, so the popup stays while the page refreshes its data.
const remind = ref(props.accountActive && Boolean(props.pass?.linkedin?.prompt));
const isOpen = (list) => !(page.props.closedDirectories ?? []).includes(list);
</script>

<template>
    <AppLayout :title="`Welcome, ${name}`">
        <div v-if="isStaff && !twoFactorEnabled" class="mb-6 rounded-md border-l-4 border-warn bg-paper px-4 py-3 text-sm text-warn">
            Your account has staff access. <a href="/app/settings/account" class="underline">Enable two-factor authentication</a> to use the admin area.
        </div>
        <div v-if="profileHidden" class="mb-6 rounded-md border-l-4 border-bad bg-paper px-4 py-3 text-sm text-bad">
            Our staff hid your profile. Only you can see it. <Link href="/app/settings/account/decisions" class="underline">See why, and how to appeal</Link>
        </div>
        <SharePrompt v-if="remind && pass?.linkedin" :pass="pass" />
        <MemberPass v-if="pass" :pass="pass" class="mb-6" />
        <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-6">
                <section class="card" aria-labelledby="steps">
                    <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 id="steps" class="text-xl font-semibold">Next steps</h2><p class="text-sm text-ink-subtle">{{ score }}% complete · <a href="/app/profile/edit" class="text-brand underline">Open my profile</a></p></div>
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
                <InviteColleagues v-if="invitation" :invitation="invitation" />
                <section class="card" aria-labelledby="activity">
                    <div class="flex flex-wrap items-baseline justify-between gap-2"><h2 id="activity" class="text-xl font-semibold">Your activity</h2><Link v-if="activity.length" href="/app/notifications" class="text-sm text-brand underline">All notifications</Link></div>
                    <ul v-if="activity.length" class="mt-2 divide-y divide-line text-sm">
                        <li v-for="a in activity" :key="a.id" class="py-3 break-words"><p class="font-semibold">{{ a.title }}</p><p class="mt-0.5 max-w-reading text-ink-muted">{{ a.body }}</p><p class="mt-0.5 text-xs text-ink-subtle">{{ a.at }}</p></li>
                    </ul>
                    <p v-else class="mt-2 text-sm text-ink-muted">Nothing yet. News about your membership and verification requests appears here.</p>
                </section>
            </div>

            <section class="card p-5" aria-labelledby="suggestions">
                <h2 id="suggestions" class="text-xl font-semibold">Suggestions</h2>
                <ul class="mt-1 divide-y divide-line text-sm">
                    <li v-if="unverifiedItem" class="py-3"><Link href="/app/profile/verification/new" class="font-semibold text-brand underline">Verify an item</Link><p class="mt-0.5 break-words text-ink-muted">"{{ unverifiedItem }}" has no check mark yet.</p></li>
                    <li v-if="!twoFactorEnabled" class="py-3"><a href="/app/settings/account" class="font-semibold text-brand underline">Turn on two-factor sign-in</a><p class="mt-0.5 text-ink-muted">Protects your account if someone learns your password.</p></li>
                    <li v-if="isOpen('researchers') || isOpen('educators')" class="py-3"><a :href="isOpen('researchers') ? '/researchers' : '/educators'" class="font-semibold text-brand underline">Find other members</a><p class="mt-0.5 text-ink-muted">Browse <DirectoryLink to="/researchers">researchers</DirectoryLink> and <DirectoryLink to="/educators">educators</DirectoryLink> by subject, organization or country.</p></li>
                    <li v-if="isOpen('experts')" class="py-3"><a href="/experts" class="font-semibold text-brand underline">Find a reviewer or expert</a><p class="mt-0.5 text-ink-muted">Members who are open to requests. You can <Link href="/app/settings/privacy#h-found" class="underline">list yourself</Link> too.</p></li>
                </ul>
            </section>
        </div>
    </AppLayout>
</template>
