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
