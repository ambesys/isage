<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import BrandMark from '../../components/BrandMark.vue';

const page = usePage();
const settings = computed(() => page.props.platform.settings);
</script>

<template>
    <main class="container-page py-12">
        <BrandMark />
        <h1 class="mt-6 text-3xl font-semibold">UI kit (development only)</h1>
        <p class="mt-2 text-ink-muted">
            Confirms the Inertia + Vue stack and that branding comes from the database, shared with Vue as props.
        </p>

        <section class="card mt-8">
            <p class="eyebrow">Brand settings shared with Vue</p>
            <pre class="mt-4 overflow-x-auto rounded-md bg-paper-alt p-4 font-mono text-xs">{{ JSON.stringify(settings, null, 2) }}</pre>
        </section>

        <section class="card mt-6">
            <p class="eyebrow">Buttons</p>
            <div class="mt-4 flex gap-3">
                <button type="button" class="btn-primary">Primary</button>
                <button type="button" class="btn-secondary">Secondary</button>
            </div>
        </section>
    </main>
</template>
