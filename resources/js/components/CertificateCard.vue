<script setup>
// The certificate of a member or an organization: open, share, or ask again for a first one.
// Slots: name (what to do when the name cannot be printed), note (after the explanation), default (below the buttons).
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import NavIcon from './NavIcon.vue';

const props = defineProps({ membership: { type: Object, required: true }, manage: Boolean, shareUrl: { type: String, default: null } });
const m = computed(() => props.membership);
const again = useForm({});
const prepare = () => again.post(`/app/membership/${m.value.ulid}/prepare`, { preserveScroll: true });
const share = () => router.post(`/app/membership/certificates/${m.value.certificate.ulid}/share`, {}, { preserveScroll: true });
</script>

<template>
    <section class="card space-y-3" aria-labelledby="cert-h">
        <h2 id="cert-h" class="text-xl font-semibold">Certificate</h2>
        <p v-if="m.needs_printable_name" role="alert" class="text-sm text-warn">The name uses a writing system our PDF generator cannot print correctly. <slot name="name" /> The verification page always shows the name as entered.</p>
        <template v-if="m.certificate">
            <p class="text-sm text-ink-muted">Verification code <span class="font-mono">{{ m.certificate.public_id }}</span>, issued {{ m.certificate.issued_at }} to <strong>{{ m.certificate.name }}</strong>.</p>
            <p class="text-sm text-ink-muted">It opens in a new window, where you can save or print it. This page and share links always give the latest version, with the current name.<slot name="note" /></p>
            <div class="flex flex-wrap gap-2">
                <a :href="`/app/membership/certificates/${m.certificate.ulid}/download`" target="_blank" rel="noopener" class="btn-primary"><NavIcon name="file-text" class="size-4" />Open certificate (PDF)<span class="sr-only">, opens in a new window</span></a>
                <button v-if="manage" type="button" class="btn-secondary" @click="share">Create 7-day share link</button>
            </div>
            <p v-if="shareUrl" class="break-all rounded-md bg-paper-alt p-3 font-mono text-xs"><a :href="shareUrl" target="_blank" rel="noopener" class="text-brand underline">{{ shareUrl }}<span class="sr-only">, opens in a new window</span></a></p>
        </template>
        <p v-else-if="m.status === 'active' && !m.needs_printable_name" class="text-sm text-ink-muted">The certificate is being prepared.</p>
        <div v-if="manage && m.status === 'active' && !m.certificate && !m.needs_printable_name" class="space-y-2 border-t border-line pt-3">
            <p class="text-sm">Is it taking longer than a few minutes?</p>
            <button type="button" class="btn-secondary" :disabled="again.processing || m.regenerations_left === 0" @click="prepare">Prepare it again</button>
            <p v-if="again.errors.certificate" role="alert" class="text-sm text-bad">{{ again.errors.certificate }}</p>
        </div>
        <slot />
    </section>
</template>
