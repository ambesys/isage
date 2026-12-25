// CSRF token for native (non-Inertia) form posts, e.g. Fortify endpoints and logout.
export const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
