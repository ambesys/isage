// The join pages: a sample certificate that fills in while the visitor types, and
// the registration form in three steps. Without this script the certificate stays
// a sample and the form is one page. Nothing here is sent anywhere.
const KEY = 'join-name';

const remembered = () => {
    try {
        return JSON.parse(sessionStorage.getItem(KEY)) ?? {};
    } catch {
        return {};
    }
};

const remember = (name) => {
    try {
        sessionStorage.setItem(KEY, JSON.stringify(name));
    } catch {
        // Storage is switched off: the visitor types the name again on the form.
    }
};

function fillCertificate() {
    const name = document.querySelector('[data-certificate-name]');
    const role = document.querySelector('[data-certificate-role]');
    const given = document.querySelector('[name="given_name"]');
    const family = document.querySelector('[name="family_name"]');
    const primary = document.querySelector('[name="primary_role"]');
    if (!name || !given) return;

    const sample = { name: name.textContent, role: role.textContent };
    const show = () => {
        const text = `${given.value.trim()} ${family?.value.trim() ?? ''}`.trim();
        name.textContent = text || sample.name;
        name.setAttribute('font-size', Math.min(27, 780 / Math.max(name.textContent.length, 1)).toFixed(1));
        role.textContent = primary?.value ? primary.selectedOptions[0].textContent : sample.role;
        remember({ given: given.value, family: family?.value ?? '' });
    };

    if (!given.value && !family?.value) {
        const before = remembered();
        given.value = before.given ?? '';
        if (family) family.value = before.family ?? '';
    }
    [given, family, primary].forEach((field) => field?.addEventListener('input', show));
    show();
}

function steps(form) {
    const parts = [...form.querySelectorAll('[data-step]')];
    const find = (name) => form.querySelector(`[data-step-${name}]`);
    const [back, next, submit] = ['back', 'next', 'submit'].map(find);
    const progress = form.querySelector('[data-steps-progress]');
    let current = Math.max(0, parts.findIndex((part) => part.querySelector('p.text-bad')));

    const show = (index, focus = true) => {
        current = index;
        parts.forEach((part, i) => { part.hidden = i !== index; });
        back.hidden = index === 0;
        next.hidden = index === parts.length - 1;
        submit.hidden = !next.hidden;
        find('number').textContent = index + 1;
        form.querySelectorAll('[data-step-bar]').forEach((bar, i) => {
            bar.classList.toggle('bg-brand', i <= index);
            bar.classList.toggle('bg-line', i > index);
        });
        if (focus) {
            progress.scrollIntoView({ block: 'nearest' });
            parts[index].querySelector('legend').focus({ preventScroll: true });
        }
    };
    // The browser's own message, at the first field that needs attention.
    const complete = () => [...parts[current].querySelectorAll('input, select')].every((field) => field.reportValidity());

    form.noValidate = true; // the browser cannot point at a field in a hidden step
    form.addEventListener('submit', (event) => {
        if (current < parts.length - 1) {
            event.preventDefault();
            if (complete()) show(current + 1);
        } else if (!complete()) {
            event.preventDefault();
        }
    });
    next.addEventListener('click', () => complete() && show(current + 1));
    back.addEventListener('click', () => show(current - 1));
    progress.hidden = false;
    show(current, false);
}

function showPassword(button) {
    const field = document.querySelector('[name="password"]');
    button.hidden = false;
    button.addEventListener('click', () => {
        const visible = field.type === 'password';
        field.type = visible ? 'text' : 'password';
        button.textContent = visible ? 'Hide password' : 'Show password';
        button.setAttribute('aria-pressed', String(visible));
    });
}

export default function join() {
    fillCertificate();
    const form = document.querySelector('[data-join-steps]');
    if (form) steps(form);
    const button = document.querySelector('[data-show-password]');
    if (button) showPassword(button);
}
