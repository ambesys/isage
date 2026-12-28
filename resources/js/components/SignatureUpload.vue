<script setup>
// Admin → Settings → Membership: the scanned signature for certificates.
import { ask } from '../ask.js';
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';

defineProps({ image: { type: String, default: null } });
const problem = ref('');
const busy = ref(false);
const options = { preserveScroll: true, preserveState: true, onStart: () => ((busy.value = true), (problem.value = '')), onError: (e) => (problem.value = e.file ?? 'This did not work.'), onFinish: () => (busy.value = false) };
function upload(event) {
    const file = event.target.files[0];
    event.target.value = '';
    if (file) router.post('/admin/settings/signature', { file }, { ...options, forceFormData: true });
}
const remove = async () => (await ask('Delete this signature image?\nCertificates will show the typed name again.', 'Delete image', { danger: true })) && router.delete('/admin/settings/signature', options);
</script>

<template>
    <div class="space-y-3 rounded-md border border-line p-4 text-sm">
        <div class="flex flex-wrap items-center gap-4">
            <span class="flex h-20 w-48 shrink-0 items-center justify-center rounded border border-line bg-paper-alt p-2">
                <img v-if="image" :src="image" alt="Signature on certificates" class="max-h-full max-w-full" />
                <span v-else class="text-xs text-ink-subtle">No image yet: the typed name is printed</span>
            </span>
            <label class="btn-secondary cursor-pointer focus-within:outline-2 focus-within:outline-offset-2">{{ busy ? 'Saving…' : image ? 'Replace image' : 'Upload image' }}<input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" :disabled="busy" @change="upload" /></label>
            <button v-if="image" type="button" class="text-bad underline" @click="remove">Delete</button>
        </div>
        <p v-if="problem" class="text-bad" role="alert">{{ problem }}</p>
        <p class="text-ink-muted">Dark ink on plain white paper, as a PNG or JPEG. The paper is removed automatically. Upload it only with the consent of the person who signs. Anyone with a certificate can copy the signature from it.</p>
    </div>
</template>
