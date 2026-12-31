<script setup>
import ProfileEditor from '../../../components/ProfileEditor.vue';
import InfoCard from '../../../components/InfoCard.vue';
import SectionEditor from '../../../components/SectionEditor.vue';

const props = defineProps({ sections: Array, countries: Object, organization: Object });
const { ulid = null, ror_id = null, name = '' } = props.organization ?? {};
const preset = (key) => (key === 'affiliations' && name ? { organization: { ulid, ror_id, name }, is_current: true } : {});
</script>

<template>
    <ProfileEditor tab="Affiliations">
        <div class="space-y-6"><SectionEditor v-for="s in sections" :key="s.key" :section="s" :countries="countries" :preset="preset(s.key)" /></div>
        <template #aside>
            <InfoCard title="No request needed"><p>Choose the place where you work or study and save. Nobody has to approve it, and it does not make you its representative.</p></InfoCard>
            <InfoCard title="Check marks"><p>An entry has no check mark until we check it. "Ask for a check" starts that. The entry then shows what was checked, and how.</p></InfoCard>
        </template>
    </ProfileEditor>
</template>
