<script setup>
// Everything about who sees the member, who finds them and who may contact them.
import { computed, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import SettingsPage from '../../../components/SettingsPage.vue';
import InfoCard from '../../../components/InfoCard.vue';
import DirectoryLink from '../../../components/DirectoryLink.vue';
import Field from '../../../components/Field.vue';
import { useUnsaved } from '../../../unsaved';

const props = defineProps({ visibility: String, sections: Array, preferences: Object, blocked: Array });
const who = useForm({ visibility: props.visibility, sections: Object.fromEntries(props.sections.map((s) => [s.key, s.visibility])) });
const found = useForm({ ...props.preferences });
useUnsaved(() => [who, found].some((f) => f.isDirty && !f.processing));

const wholeOptions = [['public', 'Everyone'], ['members', 'Signed-in members'], ['private', 'Only me']];
const columns = { public: 'Everyone', members: 'Members', connections: 'Connections', private: 'Only me' };
const hidden = computed(() => who.visibility === 'private');
const all = computed(() => Object.keys(columns).find((value) => Object.values(who.sections).every((chosen) => chosen === value)));
const setAll = (value) => Object.keys(who.sections).forEach((key) => (who.sections[key] = value));
// One button for the page. The two halves are kept by different parts of the site.
const save = () => {
    const saveFound = () => found.isDirty && found.put('/app/settings/privacy', { preserveScroll: true, onSuccess: () => found.defaults() });
    who.isDirty ? who.put('/app/profile/visibility', { preserveScroll: true, onSuccess: () => { who.defaults(); saveFound(); } }) : saveFound();
};
const busy = ref(null);
const unblock = (id) => router.delete(`/app/network/blocked/${id}`, { preserveScroll: true, onStart: () => { busy.value = id; }, onFinish: () => { busy.value = null; } });
</script>

<template>
    <SettingsPage tab="Privacy">
        <form class="space-y-6" @submit.prevent="save">
            <section class="form-card">
                <h2 id="h-sections" class="scroll-mt-24 text-xl font-semibold">Who sees your profile</h2>
                <fieldset class="mt-4">
                    <legend class="text-sm font-medium">The whole profile</legend>
                    <div class="mt-2 grid gap-2 sm:grid-cols-3">
                        <label v-for="[value, label] in wholeOptions" :key="value" class="flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2.5 text-sm" :class="who.visibility === value ? 'border-brand bg-paper-alt font-semibold' : 'border-line'">
                            <input v-model="who.visibility" type="radio" name="whole-profile" :value="value" />{{ label }}
                        </label>
                    </div>
                    <p v-if="who.errors.visibility" class="mt-1 text-sm text-bad">{{ who.errors.visibility }}</p>
                </fieldset>

                <div class="mt-5">
                    <label class="flex items-center gap-2 text-sm" :class="hidden && 'text-ink-subtle'">
                        <input type="checkbox" :checked="found.show_in_directories && !hidden" :disabled="hidden" @change="found.show_in_directories = $event.target.checked" />
                        Show me in member directories
                    </label>
                    <p class="mt-1 text-sm text-ink-muted">
                        <template v-if="hidden">Off while only you can see your profile.</template>
                        <template v-else>Lists you in <DirectoryLink to="/researchers">Researchers</DirectoryLink> or <DirectoryLink to="/educators">Educators</DirectoryLink>, depending on your roles<template v-if="who.visibility === 'members'">, for signed-in members only</template>.</template>
                    </p>
                </div>

                <p v-if="hidden" class="mt-6 rounded-md border border-line bg-paper-alt p-4 text-sm" role="status">Nobody else can open your profile. Your choices for each section are kept for when you share it again.</p>
                <template v-else>
                    <h3 class="mt-6 font-semibold">Each section</h3>
                    <p class="mt-1 text-sm text-ink-muted">"Connections" are members you are connected with.<template v-if="who.visibility === 'members'"> Your profile is for signed-in members, so "Everyone" means every member here.</template></p>
                    <!-- Phones: the four columns do not fit, so one list box for each section. -->
                    <div class="mt-3 divide-y divide-line sm:hidden">
                        <label class="flex items-center justify-between gap-3 bg-paper-alt p-2 text-sm font-semibold">All sections
                            <select :value="all ?? ''" class="w-36 shrink-0 rounded-md border border-line bg-paper px-2 py-2 font-normal" @change="setAll($event.target.value)">
                                <option value="" disabled>Mixed</option>
                                <option v-for="(name, value) in columns" :key="value" :value="value">{{ name }}</option>
                            </select>
                        </label>
                        <label v-for="s in sections" :key="s.key" class="flex items-center justify-between gap-3 p-2 text-sm">{{ s.label }}
                            <select v-model="who.sections[s.key]" class="w-36 shrink-0 rounded-md border border-line bg-paper px-2 py-2">
                                <option v-for="(name, value) in columns" :key="value" :value="value">{{ name }}</option>
                            </select>
                        </label>
                    </div>
                    <table class="mt-3 hidden w-full text-sm sm:table">
                        <thead>
                            <tr class="text-xs text-ink-subtle"><th class="py-2 text-left font-medium">Section</th><th v-for="(label, value) in columns" :key="value" scope="col" class="px-0.5 py-2 text-center font-medium">{{ label }}</th></tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            <tr class="bg-paper-alt font-semibold">
                                <th scope="row" class="py-1 pl-2 text-left">All sections</th>
                                <td v-for="(label, value) in columns" :key="value" class="text-center"><label class="inline-flex h-10 w-10 cursor-pointer items-center justify-center"><input type="radio" name="all-sections" :checked="all === value" :aria-label="`All sections: ${label}`" @change="setAll(value)" /></label></td>
                            </tr>
                            <tr v-for="s in sections" :key="s.key">
                                <th scope="row" class="py-1 pl-2 text-left font-normal"><Link :href="s.edit_url" class="hover:underline">{{ s.label }}</Link></th>
                                <td v-for="(label, value) in columns" :key="value" class="text-center"><label class="inline-flex h-10 w-10 cursor-pointer items-center justify-center"><input v-model="who.sections[s.key]" type="radio" :name="`section-${s.key}`" :value="value" :aria-label="`${s.label}: ${label}`" /></label></td>
                            </tr>
                        </tbody>
                    </table>
                </template>
            </section>

            <section class="form-card space-y-5">
                <h2 id="h-found" class="scroll-mt-24 text-xl font-semibold">More ways to be found</h2>
                <p v-if="who.visibility !== 'public'" class="text-sm text-ink-muted" role="status">Search engines cannot list your profile unless everyone can see it.</p>
                <Field v-model="found.indexing_opt_in" type="checkbox" label="Allow search engines to index my public profile" />
                <p class="-mt-3 text-sm text-ink-muted">Off by default. Only sections you have made public can ever be indexed. Your choice is recorded. Search engines may list your profile once your account is 7 days old and the profile publicly shows a headline, role, country, a subject or interest, and a workplace or a bio of at least 200 characters. Member and publication lists always stay out of search engines.</p>
                <fieldset class="space-y-3 border-t border-line pt-5">
                    <legend class="sr-only">Reviewer and expert finder</legend>
                    <p class="font-semibold">Let other members find me as</p>
                    <Field v-model="found.open_to_review" type="checkbox" label="A peer reviewer" />
                    <Field v-model="found.open_to_expert_requests" type="checkbox" label="An expert, for example for talks, advice or the media" />
                    <p class="text-sm text-ink-muted">Off by default. Lists you in <DirectoryLink to="/experts">Find a reviewer or expert</DirectoryLink>, which only signed-in members can open. Add a subject to your profile so that others can find you by field.</p>
                    <p v-if="(hidden || !found.show_in_directories) && (found.open_to_review || found.open_to_expert_requests)" class="text-sm text-warn" role="status">Nobody will find you this way while you are not shown in member directories.</p>
                </fieldset>
            </section>

            <section class="form-card space-y-2">
                <h2 id="h-contact" class="scroll-mt-24 text-xl font-semibold">Who may contact you</h2>
                <Field v-model="found.accepts_connection_requests" type="checkbox" label="Let other members ask to connect with me" />
                <p class="text-sm text-ink-muted">On by default. You decide about each request, and you can always ask others yourself.</p>
            </section>

            <section class="form-card space-y-2">
                <h2 id="h-thanks" class="scroll-mt-24 text-xl font-semibold">When we say thank you</h2>
                <Field v-model="found.thank_publicly" type="checkbox" label="You may thank me by name for inviting colleagues" />
                <p class="text-sm text-ink-muted">Off by default. We may then name you in our news e-mail or on the blog. You can switch it off at any time, but we cannot take back an e-mail that has been sent.</p>
            </section>

            <button class="btn-primary" :disabled="who.processing || found.processing">Save changes</button>
        </form>

        <section class="form-card mt-6" aria-labelledby="blocked">
            <h2 id="blocked" class="scroll-mt-24 text-xl font-semibold">Members you blocked</h2>
            <ul v-if="blocked.length" class="mt-2 divide-y divide-line">
                <li v-for="b in blocked" :key="b.id" class="flex items-center justify-between gap-4 py-4 last:pb-0">
                    <div class="min-w-0 break-words">
                        <p class="font-semibold">{{ b.name }}</p>
                        <p class="text-sm text-ink-muted">Blocked on {{ b.since }}</p>
                    </div>
                    <a :href="`/app/report/${b.username}`" class="ml-auto shrink-0 text-sm text-ink-muted underline" :aria-label="`Report ${b.name}`">Report</a>
                    <button type="button" class="btn-secondary shrink-0" :disabled="busy !== null" :aria-label="`Unblock ${b.name}`" @click="unblock(b.id)">Unblock</button>
                </li>
            </ul>
            <p v-else class="mt-2 text-sm text-ink-muted">You have not blocked anyone. To block a member, open their profile and choose "Block this member".</p>
        </section>
        <template #aside>
            <InfoCard title="How others see it">
                <p>Check the result with someone else's eyes. Save first.</p>
                <p class="grid gap-2"><a href="/app/profile/preview?as=public" class="btn-secondary">As a visitor</a><a href="/app/profile/preview?as=member" class="btn-secondary">As a member</a><a href="/app/profile/preview?as=connection" class="btn-secondary">As a connection</a></p>
            </InfoCard>
            <InfoCard title="What blocking does"><p>While signed in, you and a blocked member cannot see each other's profile or find each other in search and member lists. We do not tell them. Anyone can still see a public profile without signing in.</p></InfoCard>
        </template>
    </SettingsPage>
</template>
