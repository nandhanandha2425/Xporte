import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Runs inside the vite container (./dev vite). The dev server listens on all container interfaces, but Docker
// publishes it on 127.0.0.1:5174 only, and the browser is pointed at that address.
// The Inter font is self-hosted from resources/fonts (docs/dependencies.md); nothing is fetched from a font CDN.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/images/xporte-icon.png'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        host: '0.0.0.0',
        port: 5174,
        strictPort: true,
        origin: 'http://127.0.0.1:5174',
        hmr: {
            host: '127.0.0.1',
            clientPort: 5174,
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
