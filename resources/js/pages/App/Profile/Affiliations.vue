<script setup>
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import SectionEditor from '../../../components/SectionEditor.vue';

defineProps({ sections: Array, countries: Object });
</script>

<template>
    <ProfileEditor tab="Affiliations">
        <div class="space-y-6"><SectionEditor v-for="s in sections" :key="s.key" :section="s" :countries="countries" /></div>
        <template #aside>
            <nav class="card hidden lg:block" aria-labelledby="edit-contents">
                <h2 id="edit-contents" class="eyebrow">On this page</h2>
                <ul class="mt-2 text-sm"><li v-for="s in sections" :key="s.key"><a :href="`#${s.key}`" class="flex justify-between gap-3 py-1 hover:text-brand hover:underline">{{ s.title }}<span class="text-ink-subtle">{{ s.items.length }}<span class="sr-only"> entries</span></span></a></li></ul>
            </nav>
            <InfoCard title="Self-reported or checked?"><p>Every entry is self-reported until one is checked. "Ask for a check" starts that. The entry then shows what was checked, and how.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
