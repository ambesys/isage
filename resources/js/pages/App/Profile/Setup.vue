<script setup>
// Edit profile in small, optional steps. The forms are the ones of Edit profile.
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '../../../layouts/AppLayout.vue';
import ProfileMeter from '../../../components/ProfileMeter.vue';
import ProgressBar from '../../../components/ProgressBar.vue';
import SectionEditor from '../../../components/SectionEditor.vue';
import SideNav from '../../../components/SideNav.vue';
import AboutForm from '../../../components/profile/AboutForm.vue';
import ImportCard from '../../../components/profile/ImportCard.vue';
import InterestsForm from '../../../components/profile/InterestsForm.vue';
import PhotoForm from '../../../components/profile/PhotoForm.vue';
import SubjectsForm from '../../../components/profile/SubjectsForm.vue';
import { saveAll } from '../../../unsaved';

const props = defineProps({ step: String, hint: String, steps: Array, sections: Array, basics: Object });
const page = usePage();
const at = computed(() => props.steps.findIndex((s) => s.key === props.step));
const current = computed(() => props.steps[at.value]);
const next = computed(() => props.steps[at.value + 1]);
const back = computed(() => props.steps[at.value - 1]);
const busy = ref(false);

async function go() {
    busy.value = true;
    const saved = await saveAll();
    busy.value = false;
    if (saved) router.visit(next.value.href);
}
</script>

<template>
    <AppLayout :title="`${current.label} · Set up your profile`" heading="Set up your profile" subtitle="Every step is optional. Your membership and certificate do not depend on it.">
        <template #actions><Link href="/app" class="btn-secondary">Do this later</Link></template>
        <template #tabs>
            <div class="mb-6 lg:hidden">
                <p class="text-sm text-ink-muted">Step {{ at + 1 }} of {{ steps.length }}</p>
                <ProgressBar class="mt-2" :value="Math.round(((at + 1) / steps.length) * 100)" label="Setup steps" />
            </div>
        </template>
        <template #side><SideNav label="Setup steps" :entries="steps" :current="current.label" numbered /><ProfileMeter :links="false" /></template>

        <div :key="step">
            <h2 class="text-2xl font-semibold">{{ current.label }}</h2>
            <p class="mt-1 mb-5 max-w-reading text-ink-muted">{{ hint }}</p>
            <div class="space-y-6">
                <template v-if="step === 'about'">
                    <ImportCard />
                    <PhotoForm :profile="basics.profile" />
                    <AboutForm in-steps :profile="basics.profile" :countries="basics.countries" :languages="basics.languages" :titles="basics.titles" :suggested-country="basics.suggestedCountry" />
                </template>
                <template v-else-if="step === 'field'">
                    <SubjectsForm in-steps :subjects="basics.subjects" :suggested-subjects="basics.suggestedSubjects" />
                    <InterestsForm in-steps :interests="basics.interests" />
                </template>
                <section v-else-if="step === 'finish'" class="card" aria-label="What is next">
                    <p v-if="page.props.profileProgress.missing.length" class="font-semibold">Still open, whenever you like:</p>
                    <p v-else class="font-semibold">Your profile is complete. Thank you.</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-sm"><li v-for="m in page.props.profileProgress.missing" :key="m.label"><Link :href="m.href" class="text-brand underline">{{ m.label }}</Link></li></ul>
                    <div class="mt-5 flex flex-wrap gap-3">
                        <a :href="page.props.profileUrl" class="btn-primary">View my profile</a>
                        <Link href="/app/profile/visibility" class="btn-secondary">Choose who sees what</Link>
                        <Link href="/app/membership" class="btn-secondary">My certificate</Link>
                    </div>
                </section>
                <SectionEditor v-for="(s, i) in sections" :key="s.key" :section="s" :countries="basics.countries" :start-open="i === 0 && !s.quick" />
            </div>
            <div class="mt-8 flex flex-wrap items-center gap-3">
                <button v-if="next" type="button" class="btn-primary" :disabled="busy" @click="go">Save and continue</button>
                <Link v-if="back" :href="back.href" class="btn-secondary">Back</Link>
                <Link v-if="next" :href="next.href" class="px-2 py-2 text-sm text-ink-muted underline">Skip this step</Link>
            </div>
        </div>
    </AppLayout>
</template>
