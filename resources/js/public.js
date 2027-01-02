// Public (Blade) pages: progressive enhancement only. Primary content never depends on JS.
// Close any open <details> nav menu when clicking outside it or pressing Escape.
const closeMenus = (except = null) => {
    document.querySelectorAll('header details[open]').forEach((d) => {
        if (d !== except) d.removeAttribute('open');
    });
};

document.addEventListener('click', (event) => {
    closeMenus(event.target.closest('header details'));
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeMenus();
});

// Play each explainer picture once, when it scrolls into view. Without this
// script, or with reduced motion, the finished picture is simply shown.
if ('IntersectionObserver' in window && matchMedia('(prefers-reduced-motion: no-preference)').matches) {
    const observer = new IntersectionObserver((entries) => {
        entries.filter((e) => e.isIntersecting).forEach(({ target }) => {
            target.classList.replace('is-waiting', 'is-playing');
            observer.unobserve(target);
        });
    }, { rootMargin: '0px 0px -20% 0px' });

    document.querySelectorAll('[data-animate]').forEach((el) => {
        el.classList.add('is-waiting');
        observer.observe(el);
    });
}

// The turning globe on the home page loads only where it is shown (not on phones).
const globe = document.querySelector('[data-globe]');
if (globe && globe.getClientRects().length) import('./globe.js').then((module) => module.default(globe)).catch(() => {});

// The join pages: the certificate that fills in, and the form in three steps.
if (document.querySelector('[data-certificate-name]')) import('./join.js').then((module) => module.default()).catch(() => {});

// The pencils on the member's own profile page.
const editor = document.querySelector('[data-profile-edit]');
if (editor) import('./profileEdit.js').then((module) => module.default(editor)).catch(() => {});

// The button "Feedback" of signed-in members.
if (document.querySelector('[data-feedback]')) import('./feedback.js').then((module) => module.default()).catch(() => {});
