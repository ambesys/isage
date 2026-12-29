<script setup>
// Upload a résumé or LinkedIn's PDF, or read the ORCID record, check what we found, add it. Nothing is saved before the last step.
import { computed, reactive, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import EntryFields from '../../../components/EntryFields.vue';
import Field from '../../../components/Field.vue';
import { useUnsaved } from '../../../unsaved';

const props = defineProps({ found: { type: Object, default: null }, orcid: { type: String, default: null }, sections: { type: Object, required: true }, countries: { type: Object, required: true } });

const upload = useForm({ file: null });
const picker = ref(null);
function read() {
    upload.post('/app/profile/import', { forceFormData: true, onError: () => { upload.file = null; if (picker.value) picker.value.value = ''; } });
}

const fromOrcid = useForm({});

// What we found. "use" is the member's choice, "open" shows the fields.
const review = reactive({ basics: [], interests: [], items: [] });
watch(() => props.found, (found) => {
    if (!found) return;
    const text = { headline: 'Professional headline', bio: 'About', country_code: 'Country', city: 'City' };
    // A text the member already wrote is only replaced if they choose so.
    review.basics = Object.entries(text).filter(([key]) => found.basics[key] && found.basics[key] !== found.now[key]).map(([key, label]) => ({ key, label, value: found.basics[key], now: found.now[key], use: !found.now[key] }));
    review.interests = found.interests.map((name) => ({ name, use: true }));
    review.items = found.items.map((item, id) => ({ ...item, id, use: !item.duplicate && !item.incomplete, open: false }));
}, { immediate: true });

const groups = computed(() => Object.entries(props.sections).map(([key, s]) => ({ key, ...s, items: review.items.filter((i) => i.section === key) })).filter((g) => g.items.length));
const place = (d) => (d.organization ?? d.institution)?.name;
const month = (value) => (value ? new Date(`${value}-01T00:00`).toLocaleDateString('en-GB', { month: 'short', year: 'numeric' }) : '');
const title = (i) => i.section === 'links' ? props.sections.links.fields[0].options[i.data.type] : [i.data.position_title ?? i.data.title ?? i.data.degree_name ?? i.data.name ?? i.data.body_name, i.data.field_of_study].filter(Boolean).join(', ') || 'Without a title';
const details = ({ section, data: d }) => section === 'links' ? d.value : [
    place(d) ?? d.awarding_body ?? d.issuer ?? d.membership_role,
    'start_date' in d ? [month(d.start_date), d.is_current ? 'Present' : month(d.end_date)].filter(Boolean).join(' – ') : [d.start_year, d.end_year ?? d.year ?? d.since_year].filter(Boolean).join(' – '),
].filter(Boolean).join(' · ');

const save = useForm({});
const doubles = computed(() => review.items.filter((i) => i.duplicate).length);
const chosen = computed(() => review.basics.filter((b) => b.use).length + review.interests.filter((i) => i.use).length + review.items.filter((i) => i.use).length);
const errorsOf = (id) => Object.fromEntries(Object.entries(save.errors).filter(([key]) => key.startsWith(`items.${id}.`)).map(([key, message]) => [key.slice(`items.${id}.`.length), message]));
function add() {
    save.transform(() => ({
        basics: Object.fromEntries(review.basics.filter((b) => b.use).map((b) => [b.key, b.value])),
        interests: review.interests.filter((i) => i.use).map((i) => i.name),
        items: Object.fromEntries(review.items.filter((i) => i.use).map((i) => [i.id, { section: i.section, data: i.data }])),
    })).post('/app/profile/import/save', {
        preserveState: true, preserveScroll: true,
        onError: () => review.items.forEach((i) => { if (Object.keys(errorsOf(i.id)).length) i.open = true; }),
    });
}
useUnsaved(() => props.found !== null && chosen.value > 0 && !save.processing);
</script>

<template>
    <AppLayout :title="found ? 'Check what we found' : 'Fill in your profile'" :heading="found ? 'Check what we found' : 'Fill in your profile'"
        :subtitle="found ? 'Nothing is on your profile yet. Untick what you do not want, and correct what we got wrong.' : 'Use your résumé, your LinkedIn profile or your ORCID record. We show you what we found before anything is added.'">
        <template #actions><Link href="/app/profile/setup" class="btn-secondary">{{ found ? 'Cancel' : 'Back' }}</Link></template>

        <div v-if="!found" class="grid gap-6 lg:grid-cols-2">
            <form v-if="orcid" class="card flex flex-wrap items-center justify-between gap-4 lg:col-span-2" @submit.prevent="fromOrcid.post('/app/profile/import/orcid')">
                <div class="min-w-0 flex-1 basis-72">
                    <h2 class="flex items-center gap-2 text-xl font-semibold"><img src="/images/orcid/ORCID-iD_icon-vector.svg" alt="" width="24" height="24" class="size-6"> Your ORCID record</h2>
                    <p class="mt-1 text-sm text-ink-muted">{{ orcid }}. We read what is visible to everyone there: jobs, education, awards, memberships and keywords.</p>
                    <p v-if="fromOrcid.errors.orcid" class="mt-1 text-sm text-bad" role="alert">{{ fromOrcid.errors.orcid }}</p>
                </div>
                <button class="btn-primary" :disabled="fromOrcid.processing">{{ fromOrcid.processing ? 'Reading…' : 'Use my ORCID record' }}</button>
            </form>
            <form class="form-card space-y-4" @submit.prevent="read">
                <h2 class="text-xl font-semibold">Your file</h2>
                <div>
                    <label for="resume" class="block text-sm font-medium">PDF or Word file (.docx), at most 5 MB</label>
                    <input id="resume" ref="picker" type="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" class="file-field mt-1" :aria-invalid="!!upload.errors.file" @change="upload.file = $event.target.files[0] ?? null" />
                    <p v-if="upload.errors.file" class="mt-1 text-sm text-bad" role="alert">{{ upload.errors.file }}</p>
                </div>
                <button class="btn-primary" :disabled="!upload.file || upload.processing">{{ upload.processing ? 'Reading…' : 'Read my file' }}</button>
                <p class="text-sm text-ink-muted">We read the file on our own server and delete it straight away. We do not send it to anyone, and we skip phone numbers, e-mail and postal addresses.</p>
            </form>
            <section class="card" aria-labelledby="h-linkedin">
                <h2 id="h-linkedin" class="text-xl font-semibold">How to get your LinkedIn PDF</h2>
                <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm">
                    <li>Open your own profile on LinkedIn on a computer.</li>
                    <li>Below your name, choose “Resources” or “More”.</li>
                    <li>Choose “Save to PDF”. Your browser downloads the file.</li>
                    <li>Upload that file here.</li>
                </ol>
                <p class="mt-3 text-sm text-ink-muted">This works best with a LinkedIn profile in English. Résumés come in many layouts, so expect to correct a few entries.</p>
            </section>
        </div>

        <form v-else class="space-y-6" @submit.prevent="add">
            <p v-if="doubles" class="card text-sm" role="status"><strong>{{ doubles === 1 ? '1 possible duplicate.' : `${doubles} possible duplicates.` }}</strong> We leave these out unless you choose “Keep both”.</p>
            <section v-if="review.basics.length" class="card" aria-labelledby="h-f-basics">
                <h2 id="h-f-basics" class="text-xl font-semibold">Basic information</h2>
                <ul class="mt-3 divide-y divide-line">
                    <li v-for="b in review.basics" :key="b.key" class="space-y-2 py-4">
                        <label class="flex items-center gap-3 font-semibold"><input v-model="b.use" type="checkbox" /> {{ b.label }}</label>
                        <p v-if="b.now" class="pl-7 text-sm text-warn">This replaces what your profile says now.</p>
                        <div class="pl-7"><Field v-model="b.value" :label="`${b.label} we found`" :type="b.key === 'bio' ? 'textarea' : b.key === 'country_code' ? 'select' : 'text'" :options="countries" :maxlength="{ headline: 220, bio: 5000, city: 100 }[b.key]" :error="save.errors[`basics.${b.key}`]" /></div>
                    </li>
                </ul>
            </section>

            <section v-for="g in groups" :key="g.key" class="card" :aria-labelledby="`h-f-${g.key}`">
                <h2 :id="`h-f-${g.key}`" class="text-xl font-semibold">{{ g.title }}</h2>
                <ul class="mt-3 divide-y divide-line">
                    <li v-for="i in g.items" :key="i.id" class="py-4">
                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
                            <label class="flex min-w-0 flex-1 basis-60 items-start gap-3">
                                <input v-model="i.use" type="checkbox" class="mt-1" />
                                <span class="min-w-0 break-words"><span class="block font-semibold">{{ title(i) }}</span><span class="block text-sm text-ink-muted">{{ details(i) }}</span></span>
                            </label>
                            <button type="button" class="text-sm text-brand underline" :aria-expanded="i.open" @click="i.open = !i.open">{{ i.open ? 'Close' : 'Edit' }}<span class="sr-only"> {{ title(i) }}</span></button>
                        </div>
                        <div v-if="i.duplicate" class="mt-3 rounded-md border border-line bg-paper-alt p-3 text-sm sm:ml-7">
                            <p class="font-semibold">Possible duplicate</p>
                            <p class="mt-1 break-words">{{ i.duplicate.on_profile ? 'Your profile already has' : 'Also in this list' }}: {{ i.duplicate.text }}</p>
                            <div class="mt-3 flex flex-wrap gap-2" role="group" :aria-label="`Possible duplicate: ${title(i)}`">
                                <button v-for="choice in [{ use: false, label: 'Discard this one' }, { use: true, label: 'Keep both' }]" :key="choice.label" type="button" class="text-sm" :class="i.use === choice.use ? 'btn-primary' : 'btn-secondary'" :aria-pressed="i.use === choice.use" @click="i.use = choice.use">{{ choice.label }}</button>
                            </div>
                        </div>
                        <p v-if="i.note" class="mt-1 pl-7 text-sm text-warn">{{ i.note }}</p>
                        <p v-if="errorsOf(i.id).entry" class="mt-1 pl-7 text-sm text-bad" role="alert">{{ errorsOf(i.id).entry }}</p>
                        <div v-if="i.open" class="mt-4 max-w-form space-y-5 border-t border-line pt-4 sm:ml-7"><EntryFields :fields="g.fields" :data="i.data" :errors="errorsOf(i.id)" :countries="countries" /></div>
                    </li>
                </ul>
            </section>

            <section v-if="review.interests.length" class="card" aria-labelledby="h-f-interests">
                <h2 id="h-f-interests" class="text-xl font-semibold">Research interests</h2>
                <div class="mt-3 flex flex-wrap gap-x-6 gap-y-3"><label v-for="i in review.interests" :key="i.name" class="flex items-center gap-2 text-sm"><input v-model="i.use" type="checkbox" /> {{ i.name }}</label></div>
            </section>

            <p v-if="save.hasErrors" class="text-sm text-bad" role="alert">Nothing was added yet: please correct the entries marked in red.</p>
            <div class="flex flex-wrap items-center gap-3">
                <button class="btn-primary" :disabled="!chosen || save.processing">Add to my profile ({{ chosen }})</button>
                <Link href="/app/profile/import" class="btn-secondary">Start again</Link>
            </div>
        </form>
    </AppLayout>
</template>
