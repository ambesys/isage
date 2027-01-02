// Member area (/app) and admin (/admin): Inertia + Vue 3, client-rendered (no SSR process, see D1).
import '../css/app.css';
import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';

createInertiaApp({
    // Pages are code-split: each screen downloads only its own JavaScript.
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.vue');
        const load = pages[`./pages/${name}.vue`];
        if (!load) {
            throw new Error(`Inertia page not found: ${name}`);
        }
        return load();
    },
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
    progress: { color: '#b8954a' },
});

// The button "Feedback" of signed-in members.
if (document.querySelector('[data-feedback]')) import('./feedback.js').then((module) => module.default()).catch(() => {});
