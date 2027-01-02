<script setup>
import { useId } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import { ask } from '../../../ask.js';
import AdminLayout from '../../../layouts/AdminLayout.vue';
import Field from '../../../components/Field.vue';

const props = defineProps({ post: Object, today: String });
const id = useId();
const form = useForm({
    title: props.post?.title ?? '', summary: props.post?.summary ?? '', body: props.post?.body ?? '',
    happened_on: props.post?.happened_on ?? props.today, published: props.post?.published ?? false,
});
const save = () => {
    const options = { preserveScroll: true, onSuccess: () => form.defaults() };
    props.post ? form.put(`/admin/blog/${props.post.id}`, options) : form.post('/admin/blog', options);
};
const remove = async () => (await ask('Delete this post?\nIts address stops working.', 'Delete post', { danger: true })) && router.delete(`/admin/blog/${props.post.id}`);
</script>

<template>
    <AdminLayout :title="post ? 'Edit post' : 'New post'">
        <p class="mb-4 flex flex-wrap gap-x-4 text-sm"><Link href="/admin/blog" class="underline">All posts</Link><a v-if="post?.published" :href="post.url" target="_blank" rel="noopener" class="underline">View the post</a></p>
        <div class="grid gap-6 xl:grid-cols-[2fr_1fr] xl:items-start">
            <form class="card min-w-0 space-y-5" @submit.prevent="save">
                <Field v-model="form.title" label="Title" :maxlength="150" :error="form.errors.title" />
                <Field v-model="form.summary" label="Summary, one or two sentences" :maxlength="300" :error="form.errors.summary" />
                <div class="space-y-1">
                    <label :for="id" class="block text-sm font-medium">Text</label>
                    <textarea :id="id" v-model="form.body" rows="20" maxlength="60000" :aria-invalid="!!form.errors.body" :aria-describedby="form.errors.body ? `${id}-e` : undefined" class="block w-full rounded-md border border-line bg-paper px-3 py-2 font-mono text-sm leading-relaxed" />
                    <ul v-if="form.errors.body" :id="`${id}-e`" class="text-sm text-bad"><li v-for="m in [form.errors.body].flat()" :key="m">{{ m }}</li></ul>
                </div>
                <Field v-model="form.happened_on" type="date" label="Date shown" hint="The day the post is about. If you publish later, the post also says when it was written." :error="form.errors.happened_on" />
                <Field v-model="form.published" type="checkbox" label="Published: everybody can read it" />
                <div class="flex flex-wrap gap-3 border-t border-line pt-4">
                    <button type="submit" class="btn-primary" :disabled="form.processing">Save</button>
                    <a v-if="post && !form.isDirty" :href="`/admin/blog/${post.id}/preview`" target="_blank" rel="noopener" class="btn-secondary">Preview</a>
                    <button v-if="post" type="button" class="btn-secondary" @click="remove">Delete</button>
                </div>
            </form>
            <section class="card text-sm">
                <h2 class="text-lg font-semibold">Writing help</h2>
                <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5">
                    <dt class="font-mono">## Heading</dt><dd>Section heading (### is smaller)</dd>
                    <dt class="font-mono">- Item</dt><dd>List</dd>
                    <dt class="font-mono">**bold**</dt><dd><strong>bold</strong></dd>
                    <dt class="font-mono">[text](/contact)</dt><dd>Link</dd>
                    <dt>Empty line</dt><dd>New paragraph</dd>
                </dl>
            </section>
        </div>
    </AdminLayout>
</template>
