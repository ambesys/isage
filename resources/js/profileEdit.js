// The member's own profile page: a pencil, or a button of "My membership", opens a popup over the page.
// It shows a page of the member area in a frame (components/PopupFrame.vue), so nothing is built twice.
export default function profileEdit(dialog) {
    const frame = dialog.querySelector('iframe');
    let fallback = null;
    let ready = false;
    let timer = null;

    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-edit-part]');
        // Ctrl, Cmd or the middle button: a new tab, as for any other link.
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        open(link.dataset.editPart, link.href, link.dataset.editHeight);
    });

    function open(address, otherwise, height = '') {
        dialog.style.height = height ? `min(${height}, calc(100dvh - 2rem))` : '';
        fallback = otherwise;
        ready = false;
        frame.src = address;
        dialog.showModal();
    }

    // A link such as /app/profile/edit/photo leads here. Without its "?edit=", the page does not open the popup again after a save.
    if (dialog.dataset.open) {
        window.history.replaceState(window.history.state, '', window.location.pathname);
        open(dialog.dataset.open, window.location.href);
    }

    // Signed out in the meantime, or an error: go to the ordinary page.
    frame.addEventListener('load', () => {
        clearTimeout(timer);
        if (fallback) timer = setTimeout(() => { if (!ready && dialog.open) window.location.href = fallback; }, 4000);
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
    dialog.addEventListener('close', () => { clearTimeout(timer); fallback = null; frame.removeAttribute('src'); });
}
