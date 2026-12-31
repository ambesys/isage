// The member's own profile page: a pencil opens the form of that part over the page.
// The form is a page of the member area in a frame (App/Profile/Panel.vue), so nothing is built twice.
export default function profileEdit(dialog) {
    const frame = dialog.querySelector('iframe');
    let fallback = null;
    let ready = false;

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-edit-part]');
        // Ctrl, Cmd or the middle button: a new tab, as for any other link.
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        fallback = link.href;
        ready = false;
        frame.src = link.dataset.editPart;
        dialog.showModal();
    });

    // Signed out in the meantime, or an error: go to the ordinary page.
    frame.addEventListener('load', () => {
        if (fallback) setTimeout(() => { if (!ready && dialog.open) window.location.href = fallback; }, 4000);
    });

    window.addEventListener('message', (event) => {
        if (event.origin !== window.location.origin || event.source !== frame.contentWindow) return;
        const message = event.data?.profileEdit;
        if (message === 'ready') {
            ready = true;
            frame.focus();
        }
        if (message === 'close') dialog.close();
        if (message === 'saved') window.location.reload(); // stays at the same place on the page
    });

    // The form asks first when something is not saved.
    dialog.addEventListener('cancel', (event) => { if (ready) event.preventDefault(); });
    dialog.addEventListener('close', () => { fallback = null; frame.removeAttribute('src'); });
}
