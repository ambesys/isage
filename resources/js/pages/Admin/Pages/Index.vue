<script setup>
import { Link } from '@inertiajs/vue3';
import AdminLayout from '../../../layouts/AdminLayout.vue';
defineProps({ pages: Array });
</script>

<template>
    <AdminLayout title="Pages">
        <p class="mb-4 max-w-reading text-sm text-ink-muted">Change the text of the public pages. Work on a draft, look at the preview, then publish. Every published text is kept.</p>
        <ul class="card divide-y divide-line">
            <li v-for="p in pages" :key="p.slug" class="flex flex-wrap items-center justify-between gap-3 py-4 first:pt-0 last:pb-0">
                <div>
                    <h2 class="font-semibold">{{ p.title }} <span v-if="p.has_draft" class="ml-2 rounded-full border border-warn px-2 text-xs font-normal text-warn">Draft</span></h2>
                    <p class="text-sm text-ink-muted">{{ p.live }}</p>
                </div>
                <div class="flex gap-2">
                    <a :href="p.url" target="_blank" rel="noopener" class="btn-secondary">View<span class="sr-only"> {{ p.title }}, opens in a new tab</span></a>
                    <Link :href="`/admin/pages/${p.slug}`" class="btn-primary">Edit<span class="sr-only"> {{ p.title }}</span></Link>
                </div>
            </li>
        </ul>
    </AdminLayout>
</template>
