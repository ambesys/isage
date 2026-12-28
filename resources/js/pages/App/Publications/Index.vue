<script setup>
import { ask } from '../../../ask.js';
import { computed, reactive, ref } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import SectionEditor from '../../../components/SectionEditor.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import InfoCard from '../../../components/InfoCard.vue';
import Pagination from '../../../components/Pagination.vue';

defineProps({ publications: Object, visibility: String, orcid: String, sections: Array, countries: Object });
const SHOWN = 30;
const doi = ref('');
const state = ref('idle');
const found = ref(null);
const filter = ref('');
const form = useForm({ doi: '', author: null, author_name: '' });
const messages = {
    invalid: 'This does not look like a DOI. It starts with 10. and contains a slash, for example 10.1371/journal.pone.0115253.',
    not_found: 'We could not find a publication with this DOI in Crossref or DataCite.',
    unavailable: 'The registry did not answer. Please try again in a few minutes.',
    busy: 'That is a lot of searches in a short time. Please wait a minute.',
};

// Similar names come first, but the member always chooses.
const authors = computed(() => (found.value?.authors ?? []).map((a, position) => ({ ...a, position }))
    .filter((a) => a.name.toLowerCase().includes(filter.value.trim().toLowerCase())).sort((a, b) => b.similar - a.similar || a.position - b.position));

const ideas = reactive({ state: 'idle', works: [], page: 0, more: false });
async function suggest() {
    ideas.state = 'loading';
    try {
        const res = await fetch(`/app/publications/suggestions?page=${ideas.page + 1}`, { headers: { Accept: 'application/json' } });
        const answer = res.ok ? await res.json() : { status: res.status === 429 ? 'busy' : 'unavailable' };
        ideas.state = answer.status;
        if (answer.status !== 'found') return;
        ideas.works.push(...answer.works);
        ideas.more = answer.more;
        ideas.page++;
    } catch {
        ideas.state = 'unavailable';
    }
}
const drop = (d) => (ideas.works = ideas.works.filter((w) => w.doi !== d));
const dismiss = (work) => router.post('/app/publications/suggestions/dismiss', { doi: work.doi }, { preserveScroll: true, preserveState: true, onSuccess: () => drop(work.doi) });
function open(work) {
    doi.value = work.doi;
    look();
    document.getElementById('h-add')?.scrollIntoView({ block: 'start' });
}

async function look() {
    if (state.value === 'loading') return;
    state.value = 'loading';
    found.value = null;
    filter.value = '';
    form.reset();
    form.clearErrors();
    try {
        const res = await fetch(`/app/publications/lookup?doi=${encodeURIComponent(doi.value)}`, { headers: { Accept: 'application/json' } });
        const answer = res.ok ? await res.json() : { status: res.status === 429 ? 'busy' : 'unavailable' };
        found.value = answer.publication ?? null;
        state.value = answer.status;
    } catch {
        state.value = 'unavailable';
    }
}
function save() {
    form.doi = found.value.doi;
    form.author_name = found.value.authors[form.author]?.name ?? '';
    form.post('/app/publications', { preserveScroll: true, onSuccess: () => { drop(found.value.doi); found.value = null; state.value = 'idle'; doi.value = ''; form.reset(); } });
}
const remove = async (p) => (await ask(`Remove "${p.title}" from your profile?`, 'Remove', { danger: true })) && router.delete(`/app/publications/${p.ulid}`, { preserveScroll: true });
</script>

<template>
    <ProfileEditor tab="Publications">
        <div class="space-y-6">
            <section class="form-card space-y-5">
                <h2 id="h-add" class="scroll-mt-24 text-xl font-semibold">Add a publication</h2>
                <form class="space-y-4" @submit.prevent="look">
                    <Field v-model="doi" label="DOI" placeholder="10.1371/journal.pone.0115253" help="The DOI or its doi.org address. You find it on the first page of the publication." />
                    <button class="btn-secondary" :disabled="state === 'loading' || !doi.trim()">{{ state === 'loading' ? 'Looking…' : 'Find publication' }}</button>
                </form>
                <p v-if="messages[state]" class="text-sm" :class="{ 'text-bad': state === 'invalid' }" role="status">{{ messages[state] }}</p>
                <p v-if="!found" class="text-sm">No DOI? <Link href="/app/profile/publications/new" class="text-brand underline">Type the details yourself</Link></p>

                <form v-if="found" class="space-y-4 border-t border-line pt-5" @submit.prevent="save">
                    <div class="break-words">
                        <p class="eyebrow">{{ [found.type, found.year].filter(Boolean).join(' · ') }}</p>
                        <p class="mt-1 font-semibold">{{ found.title }}</p>
                        <p class="text-sm text-ink-muted">{{ found.place }}</p>
                        <p class="text-xs text-ink-subtle">From {{ found.source }}{{ found.license ? ` · open licence: ${found.license}` : '' }}</p>
                        <p v-if="found.retracted" class="mt-1 text-sm text-bad">The registry says that this publication was retracted. Your profile will show that.</p>
                    </div>
                    <p v-if="found.mine" class="text-sm">This publication is already on your profile.</p>
                    <p v-else-if="!found.authors.length" class="text-sm">The registry names no authors, so we cannot add this publication yet.</p>
                    <template v-else>
                        <fieldset>
                            <legend class="text-sm font-semibold">Which {{ found.role }} are you?</legend>
                            <Field v-if="found.authors.length > 10" v-model="filter" class="mt-2" label="Search the list" />
                            <ul class="mt-2 max-h-72 space-y-1 overflow-y-auto text-sm">
                                <li v-for="a in authors.slice(0, SHOWN)" :key="a.position">
                                    <label class="flex items-center gap-2 py-1"><input v-model="form.author" type="radio" name="author" :value="a.position" /> <span class="min-w-0 break-words">{{ a.name }}</span><span v-if="a.similar" class="text-xs text-ink-subtle">similar to your name</span></label>
                                </li>
                            </ul>
                            <p v-if="authors.length > SHOWN" class="mt-1 text-xs text-ink-subtle">{{ authors.length - SHOWN }} more. Search for your name.</p>
                            <p v-else-if="!authors.length" class="mt-1 text-xs text-ink-subtle">No name in the list matches.</p>
                        </fieldset>
                        <p v-if="Object.keys(form.errors).length" class="text-sm text-bad" role="alert">{{ Object.values(form.errors)[0] }}</p>
                        <button class="btn-primary" :disabled="form.processing || form.author === null">Add to my profile</button>
                        <p class="text-xs text-ink-subtle">Add only your own work. It is shown as self-reported.</p>
                    </template>
                </form>
            </section>

            <section class="card" aria-labelledby="h-ideas">
                <h2 id="h-ideas" class="text-xl font-semibold">Find my publications</h2>
                <p v-if="!orcid" class="mt-2 max-w-reading text-sm text-ink-muted"><Link href="/app/profile/linked-ids?add=links" class="text-brand underline">Add your ORCID iD to your profile</Link>, and we can look for your publications in OpenAlex. We never suggest one because of a similar name.</p>
                <template v-else>
                    <p class="mt-2 max-w-reading text-sm text-ink-muted">We look in OpenAlex for works with your ORCID iD, <span class="font-mono">{{ orcid }}</span>. Nothing is added until you choose it.</p>
                    <ul v-if="ideas.works.length" class="mt-4 max-h-[32rem] divide-y divide-line overflow-y-auto border-y border-line text-sm">
                        <li v-for="w in ideas.works" :key="w.doi" class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 py-3">
                            <span class="min-w-0 flex-1 basis-60 break-words"><span class="font-semibold">{{ w.title }}</span><br /><span class="text-xs text-ink-subtle">{{ [w.year, w.doi].filter(Boolean).join(' · ') }}</span></span>
                            <span class="flex shrink-0 gap-3 pr-2"><button type="button" class="text-brand underline" @click="open(w)">Add<span class="sr-only"> {{ w.title }}</span></button><button type="button" class="text-ink-muted underline" @click="dismiss(w)">Not mine<span class="sr-only">: {{ w.title }}</span></button></span>
                        </li>
                    </ul>
                    <p v-if="ideas.state === 'found' && !ideas.works.length" class="mt-3 text-sm" role="status">{{ ideas.more ? 'Nothing new on this page of results.' : 'Nothing new. Every work we found is on your profile, or you said it is not yours.' }}</p>
                    <p v-if="['unavailable', 'busy'].includes(ideas.state)" class="mt-3 text-sm" role="status">{{ ideas.state === 'busy' ? messages.busy : 'OpenAlex did not answer. Please try again later.' }}</p>
                    <button v-if="ideas.page === 0 || ideas.more || ideas.state === 'unavailable'" type="button" class="btn-secondary mt-4" :disabled="ideas.state === 'loading'" @click="suggest">{{ ideas.state === 'loading' ? 'Looking…' : ideas.page ? 'Show more' : 'Look for my publications' }}</button>
                </template>
            </section>

            <ul v-if="publications.data.length" class="divide-y divide-line rounded-[var(--radius-card)] border border-line bg-paper">
                <li v-for="p in publications.data" :key="p.ulid" class="flex items-start justify-between gap-4 p-4">
                    <div class="min-w-0 break-words">
                        <p class="font-semibold"><span v-if="['disputed', 'rejected'].includes(p.status)">{{ p.title }}</span><a v-else :href="p.page_url" class="hover:underline">{{ p.title }}</a></p>
                        <p v-if="p.subtitle" class="text-sm text-ink-muted">{{ p.subtitle }}</p>
                        <p class="text-xs text-ink-subtle">{{ p.meta }}</p>
                        <p v-if="p.warning" class="text-sm text-bad">{{ p.warning }}</p>
                        <p v-for="b in p.badges" :key="b" class="mt-1 text-sm font-semibold text-ok">{{ b }}</p>
                        <p v-if="p.status === 'disputed'" class="mt-1 text-sm text-warn">Hidden. Another member is confirmed as this author.</p>
                        <p v-if="p.status === 'rejected'" class="mt-1 text-sm text-warn">Hidden by our staff. {{ p.note }}</p>
                        <p v-if="p.status !== 'confirmed'" class="mt-1 text-sm"><Link :href="`/app/profile/verification/new?type=authorship&target=${p.ulid}`" class="text-brand underline">Ask us to check that you are the author<span class="sr-only"> of {{ p.title }}</span></Link></p>
                    </div>
                    <div class="flex shrink-0 gap-3 text-sm">
                        <Link v-if="p.typed && p.status !== 'confirmed'" :href="`/app/profile/publications/${p.ulid}/edit`" class="text-brand underline">Edit<span class="sr-only"> {{ p.title }}</span></Link>
                        <button v-if="p.status !== 'rejected'" type="button" class="text-bad underline" @click="remove(p)">Remove<span class="sr-only"> {{ p.title }}</span></button>
                    </div>
                </li>
            </ul>
            <EmptyState v-else text="No publications on your profile yet." />
            <Pagination :links="publications.links" />
            <SectionEditor v-for="s in sections" :key="s.key" :section="s" :countries="countries" />
        </div>
        <template #aside>
            <InfoCard title="How this works"><p>We take the details from Crossref or DataCite, so you do not have to type them. You choose which author you are.</p><p>We do not copy the abstract or the full text. Your publication page links to the publisher.</p></InfoCard>
            <InfoCard title="Self-reported or confirmed?"><p>Everything you add is self-reported. If you ask, our staff check that you are the author. Only one member can be confirmed for each author.</p></InfoCard>
            <InfoCard title="Who sees this"><p><strong class="text-ink">{{ visibility }}</strong> · <a href="/app/profile/visibility" class="text-brand underline">Change</a></p></InfoCard>
            <InfoCard title="No DOI?"><p>Many theses, reports and older books have none. <Link href="/app/profile/publications/new" class="text-brand underline">Type the details yourself</Link>.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
