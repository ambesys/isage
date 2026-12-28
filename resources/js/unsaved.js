// Asks before leaving a page with changes that are not saved.
import { onBeforeUnmount, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';

const checks = new Set();
const unsaved = () => [...checks].some((check) => check());
const onLeave = (e) => { if (unsaved()) e.preventDefault(); };
let stop = null;

/** @param {() => boolean} check true while this form has unsaved changes */
export function useUnsaved(check) {
    onMounted(() => {
        checks.add(check);
        if (checks.size > 1) return;
        stop = router.on('before', ({ detail: { visit } }) => visit.method !== 'get' || !unsaved() || confirm('You have changes that are not saved. Leave without saving?'));
        window.addEventListener('beforeunload', onLeave);
    });
    onBeforeUnmount(() => {
        checks.delete(check);
        if (checks.size) return;
        stop?.();
        window.removeEventListener('beforeunload', onLeave);
    });
}
