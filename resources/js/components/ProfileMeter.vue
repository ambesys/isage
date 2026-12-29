<script setup>
// How complete the profile is, with the next things to add. Only the member sees it.
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import ProgressBar from './ProgressBar.vue';

defineProps({ links: { type: Boolean, default: true } });
const progress = computed(() => usePage().props.profileProgress);
</script>

<template>
    <section v-if="progress" class="card" aria-label="Profile completeness">
        <div class="flex flex-wrap items-baseline justify-between gap-x-2"><h2 class="eyebrow">Profile {{ progress.score }}% complete</h2><span class="text-xs text-ink-subtle">Only you see this</span></div>
        <ProgressBar class="mt-3" :value="progress.score" label="Profile completeness" />
        <ul v-if="links && progress.missing.length" class="mt-3 space-y-1 text-sm">
            <li v-for="m in progress.missing.slice(0, 3)" :key="m.label"><Link :href="m.href" class="text-brand underline">{{ m.label }}</Link></li>
        </ul>
    </section>
</template>
