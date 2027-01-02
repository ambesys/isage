// The button "Feedback" of signed-in members (resources/views/components/feedback.blade.php).
export default function feedback() {
    const dialog = document.querySelector('[data-feedback]');
    const button = document.querySelector('[data-feedback-open]');
    if (!dialog || !button) return;
    const form = dialog.querySelector('form');
    const text = form.elements.body;
    const send = form.querySelector('button');
    const status = dialog.querySelector('[role="status"]');
    const say = (message, good = false) => {
        status.textContent = message;
        status.className = `mt-3 text-sm font-semibold ${good ? 'text-ok' : 'text-bad'}`;
    };

    button.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) return;
        event.preventDefault();
        form.hidden = false;
        say('');
        dialog.showModal();
        text.focus();
    });
    dialog.querySelector('[data-feedback-close]').addEventListener('click', () => dialog.close());

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        send.disabled = true;
        say('');
        try {
            const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({ body: text.value, page: window.location.pathname }),
            });
            if (response.ok) {
                form.reset();
                form.hidden = true;
                say('Thank you. We read every message.', true);
            } else {
                const problem = response.status === 422 ? (await response.json()).errors?.body?.[0] : null;
                say(problem ?? (response.status === 429 ? 'You sent several messages already. Please try again later.' : 'It was not sent. Reload the page and try again.'));
            }
        } catch {
            say('It was not sent. Check your connection and try again.');
        }
        send.disabled = false;
    });
}
