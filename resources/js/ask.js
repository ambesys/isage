// Asks a question in a popup of our own, instead of the browser's plain alert.
// The browser's <dialog> keeps the keyboard inside, closes on Escape and gives the focus back.

const make = (tag, className, text = '') => Object.assign(document.createElement(tag), { className, textContent: text });

/**
 * @param {string} question The first line is the heading, the rest is the explanation.
 * @param {string} yes What the button does, such as "Delete draft".
 * @param {{danger?: boolean, no?: string}} options danger: for something that is hard to undo.
 * @returns {Promise<boolean>}
 */
export function ask(question, yes, { danger = false, no = 'Cancel' } = {}) {
    const [title, ...rest] = question.split('\n');
    const dialog = make('dialog', 'popup');
    const heading = make('h2', 'text-xl font-semibold break-words', title);
    const more = make('p', 'mt-2 text-sm whitespace-pre-line break-words text-ink-muted', rest.join('\n'));
    const buttons = make('div', 'mt-6 flex flex-wrap justify-end gap-3');
    const cancel = make('button', 'btn-secondary', no);
    const go = make('button', danger ? 'btn-primary bg-bad' : 'btn-primary', yes);

    heading.id = 'popup-question';
    more.id = 'popup-more';
    dialog.setAttribute('aria-labelledby', heading.id);
    if (more.textContent) dialog.setAttribute('aria-describedby', more.id);
    cancel.type = go.type = 'button';
    buttons.append(cancel, go);
    dialog.append(heading, ...(more.textContent ? [more] : []), buttons);

    return new Promise((resolve) => {
        cancel.onclick = () => dialog.close();
        go.onclick = () => dialog.close('yes');
        dialog.onclick = (e) => {
            const box = dialog.getBoundingClientRect();
            const outside = e.clientX < box.left || e.clientX > box.right || e.clientY < box.top || e.clientY > box.bottom;
            // Enter on a button also counts as a click, at 0, 0.
            if (e.target === dialog && outside) dialog.close();
        };
        dialog.onclose = () => {
            dialog.remove();
            resolve(dialog.returnValue === 'yes');
        };
        document.body.append(dialog);
        dialog.showModal();
        // The safe answer has the focus when the other one is hard to undo.
        (danger ? cancel : go).focus();
    });
}
