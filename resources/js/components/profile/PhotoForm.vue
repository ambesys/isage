<script setup>
import { useForm } from '@inertiajs/vue3';

defineProps({ profile: { type: Object, required: true } });
const photo = useForm({ photo: null });
function uploadPhoto(e) {
    photo.photo = e.target.files[0];
    photo.post('/app/profile/photo', { forceFormData: true, preserveScroll: true, onFinish: () => (e.target.value = '') });
}
const removePhoto = () => photo.delete('/app/profile/photo', { preserveScroll: true });
</script>

<template>
    <section class="card" aria-labelledby="h-photo">
        <h2 id="h-photo" class="scroll-mt-24 text-xl font-semibold">Photo</h2>
        <div class="mt-4 flex items-center gap-4">
            <img v-if="profile.photo_url" :src="profile.photo_url" alt="Your profile photo" class="h-20 w-20 rounded-full object-cover" />
            <label class="btn-secondary cursor-pointer">
                Upload photo <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" @change="uploadPhoto" />
            </label>
            <button v-if="profile.photo_url" type="button" class="text-sm text-bad underline" @click="removePhoto">Remove</button>
        </div>
        <p class="mt-2 text-xs text-ink-subtle">JPEG, PNG or WebP, up to 4 MB. Location and camera metadata are removed.</p>
        <p v-if="photo.errors.photo" class="text-sm text-bad">{{ photo.errors.photo }}</p>
    </section>
</template>
