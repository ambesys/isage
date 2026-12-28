import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
    plugins: [
        laravel({
            // public.js → Blade public pages (no Vue); app.js → Inertia member/admin area.
            input: ['resources/css/app.css', 'resources/js/public.js', 'resources/js/analytics.js', 'resources/js/app.js'],
            refresh: ['resources/views/**', 'modules/**/resources/views/**', 'modules/**/routes/**'],
        }),
        tailwindcss(),
        vue({
            template: { transformAssetUrls: { base: null, includeAbsolute: false } },
        }),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
