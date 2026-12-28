<script setup>
// The main links of resources/views/components/layout/footer.blade.php, for the pages behind the sign-in.
const links = [['Help', '/help'], ['Contact', '/contact'], ['Privacy', '/privacy'], ['Terms', '/terms'], ['Accessibility', '/accessibility']];
</script>

<template>
    <footer class="border-t border-line text-sm text-ink-muted">
        <nav aria-label="Help and policies" class="container-page py-5">
            <ul class="flex flex-wrap gap-x-6 gap-y-2">
                <li v-for="[label, href] in links" :key="href"><a :href="href" class="inline-block py-1 hover:text-brand hover:underline">{{ label }}</a></li>
            </ul>
        </nav>
    </footer>
</template>
