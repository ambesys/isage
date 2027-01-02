<script setup>
// Suggests adding the certificate to LinkedIn or, another day, sharing a post.
// Which one, and how often, is decided on the server (Modules\Membership\Services\SharePrompts).
import { computed, onMounted, ref } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import LinkedInAdd from './LinkedInAdd.vue';
import Popup from './Popup.vue';
import SharePost from './SharePost.vue';

const props = defineProps({ pass: { type: Object, required: true } });
const kind = ref(props.pass.linkedin.prompt);
const popup = ref(null);
const http = useHttp({ kind: '', answer: '' });
const tell = async (answer, about = kind.value) => {
    Object.assign(http, { kind: about, answer });
    // If this fails, the popup simply comes back another time.
    await http.post('/app/membership/prompts').catch(() => {});
};
const title = computed(() => (kind.value === 'linkedin' ? 'Add your credential to LinkedIn' : 'Share your membership'));
const end = () => { tell('end'); popup.value.close(); };
// The member has just done the first, so the second may follow at once.
async function added() {
    const next = props.pass.linkedin.post_open;
    if (!next) popup.value.close();
    await tell('end', 'linkedin');
    if (next) { kind.value = 'post'; tell('shown'); }
}
onMounted(() => { popup.value.open(); tell('shown'); });
</script>

<template>
    <Popup ref="popup" :title="title" :icon="kind === 'linkedin' ? 'linkedin' : 'share'" wide>
        <LinkedInAdd v-if="kind === 'linkedin'" :linkedin="pass.linkedin" :certificate="pass.certificate_ulid" @added="added"><button type="button" class="btn-secondary" @click="popup.close()">Not now</button></LinkedInAdd>
        <template v-else>
            <p class="mb-4 text-sm text-ink-muted">Tell your colleagues. The post links to {{ pass.profile?.visibility === 'public' ? 'your profile' : 'a page that confirms your membership' }}.</p>
            <SharePost :post="pass.linkedin.post" :certificate="pass.certificate_ulid" @shared="tell('end')"><button type="button" class="btn-secondary" @click="popup.close()">Close</button></SharePost>
        </template>
        <button type="button" class="mt-3 min-h-11 text-sm text-brand underline" @click="end">{{ kind === 'linkedin' ? "I already added it, or don't ask again" : "Don't ask again" }}</button>
    </Popup>
</template>
