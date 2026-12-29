<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <section class="card flex flex-wrap items-center justify-between gap-4 bg-paper-alt" aria-labelledby="h-import">
        <div class="min-w-0 flex-1 basis-72">
            <h2 id="h-import" class="text-lg font-semibold">Save time: use your résumé or LinkedIn</h2>
            <p class="mt-1 text-sm text-ink-muted">Upload a file and we fill in your jobs and degrees. You check everything before it is added, and we do not keep the file.</p>
        </div>
        <Link href="/app/profile/import" class="btn-primary">Fill from a file</Link>
    </section>
</template>
