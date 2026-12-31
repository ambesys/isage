// Asks before leaving a page with changes that are not saved.
import { onBeforeUnmount, onMounted } from 'vue';
import { router } from '@inertiajs/vue3';
import { ask } from './ask.js';

const checks = new Set();
const savers = new Map();
const unsaved = () => [...checks].some((check) => check());
export const hasUnsaved = unsaved;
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

/** Sends an Inertia form. Resolves to true when it was saved. */
export const send = (form, method, url, options = {}) => new Promise((resolve) => {
    let saved = false;
    form[method](url, { preserveScroll: true, ...options, onSuccess: (page) => { saved = true; options.onSuccess?.(page); }, onFinish: () => resolve(saved) });
});

/** Saves every changed form on the page, one after the other. Stops at the first with a mistake. */
export async function saveAll() {
    for (const [check, save] of [...savers]) if (check() && !(await save())) return false;
    return true;
}

/**
 * @param {() => boolean} check true while this form has unsaved changes
 * @param {() => Promise<boolean>} save lets saveAll() save this form
 */
export function useUnsaved(check, save = null) {
    onMounted(() => {
        checks.add(check);
        if (save) savers.set(check, save);
        if (checks.size > 1) return;
        stop = router.on('before', before);
        window.addEventListener('beforeunload', onLeave);
    });
    onBeforeUnmount(() => {
        checks.delete(check);
        savers.delete(check);
        if (checks.size) return;
        stop?.();
        window.removeEventListener('beforeunload', onLeave);
    });
}
