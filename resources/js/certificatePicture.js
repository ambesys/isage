// A picture of the member's certificate for a page or a popup: { blob, src, name }, or null when it cannot be made.
import { onMounted, ref } from 'vue';

export function useCertificatePicture(certificate) {
    const picture = ref(null);
    const drawing = ref(true);
    onMounted(async () => {
        try {
            const { certificateImage } = await import('./certificateImage.js');
            const blob = await certificateImage(`/app/membership/certificates/${certificate}/download`);
            const src = await new Promise((done) => { const r = new FileReader(); r.onload = () => done(r.result); r.readAsDataURL(blob); });
            picture.value = { blob, src, name: 'membership-certificate.png' };
        } catch {
            picture.value = null; // everything else still works
        }
        drawing.value = false;
    });

    return { picture, drawing };
}
