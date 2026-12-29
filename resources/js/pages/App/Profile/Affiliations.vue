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
            <InfoCard title="Self-reported or checked?"><p>Every entry is self-reported until one is checked. "Ask for a check" starts that. The entry then shows what was checked, and how.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
