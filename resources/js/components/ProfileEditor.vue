<script setup>
// Frame of every Edit profile tab: title with "View profile", the tabs, and the completeness meter at the side.
import { computed, nextTick, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLayout from '../layouts/AppLayout.vue';

const props = defineProps({ tab: { type: String, required: true }, title: { type: String, default: null } });
const page = usePage();
const tabs = computed(() => [
    { label: 'Basics', href: '/app/profile/basics' },
    { label: 'Affiliations', href: '/app/profile/affiliations' },
    { label: 'Linked IDs', href: '/app/profile/linked-ids' },
    { label: 'Publications', href: '/app/profile/publications' },
    { label: 'Visibility', href: '/app/profile/visibility' },
    { label: 'Verification', href: '/app/profile/verification', waiting: page.props.verificationWaiting },
]);
const progress = computed(() => page.props.profileProgress);
const bar = ref(null);
onMounted(async () => {
    await nextTick();
    // On phones the row scrolls sideways: keep the current tab in sight.
    const current = bar.value?.querySelector('[aria-current]');
    if (current) bar.value.scrollLeft = current.offsetLeft - (bar.value.clientWidth - current.offsetWidth) / 2;
});
</script>

<template>
    <AppLayout :title="props.title ?? `${props.tab} · Edit profile`" heading="Edit profile">
        <template #actions><a v-if="page.props.profileUrl" :href="page.props.profileUrl" class="btn-secondary">View profile</a></template>
        <template #tabs>
            <nav aria-label="Edit profile" class="mb-6 border-b border-line">
                <ul ref="bar" class="tab-row relative flex gap-1 overflow-x-auto text-sm font-medium">
                    <li v-for="t in tabs" :key="t.href" class="shrink-0">
                        <Link :href="t.href" class="flex items-center gap-2 border-b-2 px-3 py-3" :class="t.label === props.tab ? 'border-brand text-brand' : 'border-transparent text-ink-muted hover:text-brand'" :aria-current="t.label === props.tab ? 'page' : undefined">
                            {{ t.label }}<span v-if="t.waiting" class="min-w-5 rounded-full bg-brand px-1.5 text-center text-xs leading-5 text-white">{{ t.waiting }}<span class="sr-only"> waiting for you</span></span>
                        </Link>
                    </li>
                </ul>
            </nav>
        </template>
        <h2 v-if="props.title" class="mb-4 text-2xl font-semibold">{{ props.title }}</h2>
        <slot />
        <template #aside>
            <section v-if="progress" class="card" aria-labelledby="progress-h">
                <div class="flex items-baseline justify-between gap-2"><h2 id="progress-h" class="eyebrow">Profile {{ progress.score }}% complete</h2><span class="text-xs text-ink-subtle">Only you see this</span></div>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-line" aria-hidden="true"><div class="h-full bg-secondary" :style="{ width: `${progress.score}%` }"></div></div>
                <ul v-if="progress.missing.length" class="mt-3 space-y-1 text-sm">
                    <li v-for="m in progress.missing.slice(0, 3)" :key="m.label"><Link :href="m.href" class="text-brand underline">{{ m.label }}</Link></li>
                </ul>
            </section>
            <slot name="aside" />
        </template>
    </AppLayout>
</template>
