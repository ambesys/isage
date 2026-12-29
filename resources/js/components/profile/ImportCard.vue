<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <section class="card flex flex-wrap items-center justify-between gap-4 bg-paper-alt" aria-labelledby="h-import">
        <div class="min-w-0 flex-1 basis-72">
            <h2 id="h-import" class="text-lg font-semibold">Save time: use your résumé, LinkedIn or ORCID</h2>
            <p class="mt-1 text-sm text-ink-muted">We fill in your jobs and degrees for you. You check everything before it is added, and we do not keep your file.</p>
        </div>
        <Link href="/app/profile/import" class="btn-primary">Fill in for me</Link>
    </section>
</template>
