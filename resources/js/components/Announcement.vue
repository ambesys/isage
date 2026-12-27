<script setup>
// The same announcement as on public pages (components/layout/announcement.blade.php).
import { usePage } from '@inertiajs/vue3';

const page = usePage();
</script>

<template>
    <aside v-if="page.props.announcement" aria-label="Announcement" class="border-b border-line bg-sage-tint text-ink">
        <p class="container-page py-3 text-sm break-words">{{ page.props.announcement.text }} <a v-if="page.props.announcement.url" :href="page.props.announcement.url" class="font-semibold text-brand underline">{{ page.props.announcement.link }}</a></p>
    </aside>
</template>
