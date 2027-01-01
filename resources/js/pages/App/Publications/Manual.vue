<script setup>
import { computed, ref, watch } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import ProfileEditor from '../../../components/ProfileEditor.vue';
import Field from '../../../components/Field.vue';
import InfoCard from '../../../components/InfoCard.vue';

const props = defineProps({ ulid: String, values: Object, types: Object });
const form = useForm({ type: null, title: '', role: 'author', container: '', publisher: '', year: null, volume: '', issue: '', pages: '', url: '', ...props.values });

const names = ref(props.values.authors.join('\n'));
const list = computed(() => names.value.split('\n').map((n) => n.trim()).filter(Boolean));
// The choice follows the name, so adding someone above does not change who you are.
const me = ref(props.values.authors[props.values.author] ?? null);
watch(list, (now, before) => {
    if (now.includes(me.value)) return;
    const at = before.indexOf(me.value);
    me.value = now.length === before.length ? (now[at] ?? null) : null;
});

const place = computed(() => ({ thesis: 'University', book: 'Series', report: 'Organization or series', book_chapter: 'Title of the book', conference_paper: 'Conference or proceedings', proceedings: 'Conference' })[form.type] ?? 'Journal, book or place');
const listError = computed(() => Object.entries(form.errors).find(([key]) => key.startsWith('authors'))?.[1]);
function save() {
    form.transform((data) => ({ ...data, authors: list.value, author: me.value === null ? null : list.value.indexOf(me.value) }));
    props.ulid ? form.put(`/app/publications/${props.ulid}`) : form.post('/app/publications/manual');
}
</script>

<template>
    <ProfileEditor tab="Publications" :title="ulid ? 'Edit publication' : 'Add a publication without a DOI'">
        <p class="mb-4 text-sm"><Link href="/app/profile/publications" class="text-brand underline">← Back to publications</Link></p>
        <form class="form-card space-y-5" @submit.prevent="save">
            <Field v-model="form.type" type="select" label="Type" :options="types" required :error="form.errors.type" />
            <Field v-model="form.title" label="Title" required :maxlength="1000" :error="form.errors.title" />
            <Field v-model="form.role" type="select" label="The names below are" :options="{ author: 'Authors', editor: 'Editors' }" required :error="form.errors.role" />
            <Field v-model="names" type="textarea" label="Names, one on each line" required help="In the order and spelling of the publication, with your own name." :error="listError" />
            <fieldset v-if="list.length">
                <legend class="text-sm font-medium">Which name is yours?<span class="text-bad" aria-hidden="true"> *</span></legend>
                <ul class="mt-1 max-h-60 overflow-y-auto text-sm">
                    <li v-for="(name, i) in list" :key="i"><label class="flex items-center gap-2 py-1"><input v-model="me" type="radio" name="me" :value="name" /> <span class="min-w-0 break-words">{{ name }}</span></label></li>
                </ul>
                <p v-if="form.errors.author" class="text-sm text-bad">{{ form.errors.author }}</p>
            </fieldset>
            <Field v-model="form.container" :label="place" :maxlength="500" :error="form.errors.container" />
            <Field v-model="form.publisher" label="Publisher" :maxlength="300" :error="form.errors.publisher" />
            <div class="grid gap-5 sm:grid-cols-2">
                <Field v-model="form.year" type="number" label="Year" required :error="form.errors.year" />
                <Field v-model="form.pages" label="Pages" :maxlength="50" :error="form.errors.pages" />
                <Field v-model="form.volume" label="Volume" :maxlength="50" :error="form.errors.volume" />
                <Field v-model="form.issue" label="Issue" :maxlength="50" :error="form.errors.issue" />
            </div>
            <Field v-model="form.url" type="url" label="Web address" placeholder="https://" help="A page where people can find it, such as a library or repository." :maxlength="500" :error="form.errors.url" />
            <div class="flex gap-3">
                <button class="btn-primary" :disabled="form.processing">{{ ulid ? 'Save' : 'Add to my profile' }}</button>
                <Link href="/app/profile/publications" class="btn-secondary">Cancel</Link>
            </div>
        </form>
        <template #aside>
            <InfoCard title="Has it got a DOI?"><p>Then <Link href="/app/profile/publications" class="text-brand underline">add it by DOI</Link>. The details come from the registry, and your co-authors can list the same publication.</p></InfoCard>
            <InfoCard title="How it is shown"><p>Without a check mark, and with a note that you typed the details. We do not create profiles for the other people you name.</p></InfoCard>
            <InfoCard v-if="ulid" title="If you asked for a check"><p>Saving a change ends an open authorship check, because our staff would be looking at old details. You can ask again.</p></InfoCard>
            <InfoCard v-else title="Getting it confirmed"><p>After you add it, you can ask our staff to check that you are the author. Once confirmed, you can no longer change the details.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
