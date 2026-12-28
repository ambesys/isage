// Asks before leaving a page with changes that are not saved.
import { onBeforeUnmount, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { ask } from './ask.js';

const checks = new Set();
const unsaved = () => [...checks].some((check) => check());
const onLeave = (e) => { if (unsaved()) e.preventDefault(); };
let stop = null;
let leaving = false;

// Inertia needs the answer at once, so the visit stops here and starts again after a yes.
function before({ detail: { visit } }) {
    if (leaving || visit.method !== 'get' || visit.prefetch || !unsaved()) return true;
    ask('Leave without saving?\nYour changes on this page are lost.', 'Leave', { danger: true, no: 'Stay' }).then((yes) => {
        if (!yes) return;
        leaving = true;
        router.visit(visit.url, { only: visit.only, replace: visit.replace, preserveScroll: visit.preserveScroll, preserveState: visit.preserveState, onFinish: () => { leaving = false; } });
    });

    return false;
}

/** @param {() => boolean} check true while this form has unsaved changes */
export function useUnsaved(check) {
    onMounted(() => {
        checks.add(check);
        if (checks.size > 1) return;
        stop = router.on('before', before);
        window.addEventListener('beforeunload', onLeave);
    });
    onBeforeUnmount(() => {
        checks.delete(check);
        if (checks.size) return;
        stop?.();
        window.removeEventListener('beforeunload', onLeave);
    });
}
