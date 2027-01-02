<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
defineProps({ posts: Array });
</script>

<template>
    <AdminLayout title="Blog">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-reading text-sm text-ink-muted">News for everybody. A draft is seen by staff only.</p>
            <Link href="/admin/blog/new" class="btn-primary">New post</Link>
        </div>
        <p v-if="!posts.length" class="card">No posts yet.</p>
        <ul v-else class="card divide-y divide-line">
            <li v-for="p in posts" :key="p.id" class="flex flex-wrap items-center justify-between gap-3 py-4 first:pt-0 last:pb-0">
                <div class="min-w-0">
                    <h2 class="font-semibold">{{ p.title }} <span v-if="!p.published" class="ml-2 rounded-full border border-warn px-2 text-xs font-normal text-warn">Draft</span></h2>
                    <p class="text-sm text-ink-muted">{{ p.day }}</p>
                </div>
                <div class="flex gap-2">
                    <a v-if="p.published" :href="p.url" target="_blank" rel="noopener" class="btn-secondary">View<span class="sr-only"> {{ p.title }}, opens in a new tab</span></a>
                    <Link :href="`/admin/blog/${p.id}`" class="btn-primary">Edit<span class="sr-only"> {{ p.title }}</span></Link>
                </div>
            </li>
        </ul>
    </AdminLayout>
</template>
