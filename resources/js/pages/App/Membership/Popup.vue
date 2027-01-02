<script setup>
// "Add credential to LinkedIn" or "Share a post", in a popup over the member's own profile page.
import { ref } from 'vue';
import { useHttp } from '@inertiajs/vue3';
import LinkedInAdd from '../../../components/LinkedInAdd.vue';
import PopupFrame from '../../../components/PopupFrame.vue';
import SharePost from '../../../components/SharePost.vue';

const props = defineProps({ kind: { type: String, required: true }, pass: { type: Object, required: true } });
const frame = ref(null);
// Done once, so Home need not suggest it any more.
const http = useHttp({ kind: props.kind, answer: 'end' });
const done = () => http.post('/app/membership/prompts').catch(() => {});
const added = async () => { await done(); frame.value.close(); };
</script>

<template>
    <PopupFrame ref="frame" :title="kind === 'linkedin' ? 'Add your credential to LinkedIn' : 'Share a post'">
        <section class="card">
            <LinkedInAdd v-if="kind === 'linkedin'" :linkedin="pass.linkedin" :certificate="pass.certificate_ulid" @added="added" />
            <SharePost v-else :post="pass.linkedin.post" :certificate="pass.certificate_ulid" @shared="done" />
        </section>
    </PopupFrame>
</template>
