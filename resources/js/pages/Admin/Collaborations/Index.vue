<script setup>
import { ref } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Field from '../../../components/Field.vue';
import Pagination from '../../../components/Pagination.vue';

const props = defineProps({ show: String, counts: Object, posts: Object, canAct: Boolean });
const tabs = [{ key: 'pending', label: 'To check' }, { key: 'open', label: 'Online' }, { key: 'returned', label: 'Returned' }];
const empty = { pending: 'Nothing to check.', open: 'No requests are online.', returned: 'No returned requests.' };
const returning = ref(null);
const form = useForm({ note: '', version: '' });
const send = (p, action) => { form.version = p.version; form.post(`/admin/collaborations/${p.id}/${action}`, { preserveScroll: true, onSuccess: () => { returning.value = null; form.reset(); } }); };
const open = (p) => { form.reset(); form.clearErrors(); returning.value = p.id; };
</script>

<template>
    <AdminLayout title="Collaboration requests">
        <nav aria-label="Requests" class="mb-4 flex flex-wrap gap-2 text-sm">
            <Link v-for="t in tabs" :key="t.key" :href="`/admin/collaborations?show=${t.key}`" class="rounded-md px-3 py-2" :class="show === t.key ? 'bg-brand text-white' : 'border border-line bg-paper'" :aria-current="show === t.key ? 'page' : undefined">{{ t.label }} ({{ counts[t.key] }})</Link>
        </nav>
        <p v-if="form.errors.post" class="card mb-4 text-sm text-bad" role="alert">{{ form.errors.post }}</p>
        <ul v-if="props.posts.data.length" class="space-y-4">
            <li v-for="p in props.posts.data" :key="p.id" class="card space-y-3 break-words">
                <div>
                    <p class="eyebrow">{{ p.type }}</p>
                    <h2 class="text-lg font-semibold">{{ p.title }}</h2>
                    <p class="text-sm text-ink-muted">By <Link :href="`/admin/members/${p.author.ulid}`" class="text-brand underline">{{ p.author.name }}</Link> · {{ p.on }}</p>
                </div>
                <p class="max-w-reading whitespace-pre-line">{{ p.description }}</p>
                <p v-if="p.expertise" class="max-w-reading whitespace-pre-line text-sm"><strong>Expertise needed:</strong> {{ p.expertise }}</p>
                <p class="text-sm text-ink-subtle">{{ p.details }}</p>
                <p v-if="p.note" class="border-l-2 border-warn pl-3 text-sm"><strong>Told the author:</strong> {{ p.note }}</p>
                <template v-if="canAct && show !== 'returned'">
                    <form v-if="returning === p.id" class="max-w-reading space-y-3" @submit.prevent="send(p, 'return')">
                        <Field v-model="form.note" type="textarea" label="What should the author change?" required :maxlength="1000" :error="form.errors.note" help="The author reads this. They can change the request and send it again." />
                        <div class="flex flex-wrap gap-3"><button class="btn-primary" :disabled="form.processing">Return to the author</button><button type="button" class="btn-secondary" @click="returning = null">Cancel</button></div>
                    </form>
                    <div v-else class="flex flex-wrap gap-3">
                        <button v-if="show === 'pending'" type="button" class="btn-primary" :disabled="form.processing" :aria-label="`Accept ${p.title}`" @click="send(p, 'accept')">Accept</button>
                        <button type="button" class="btn-secondary" :disabled="form.processing" :aria-label="`Return ${p.title}`" @click="open(p)">{{ show === 'open' ? 'Take offline' : 'Return' }}</button>
                    </div>
                </template>
            </li>
        </ul>
        <EmptyState v-else :text="empty[show]" />
        <Pagination :links="props.posts.links" />
    </AdminLayout>
</template>
