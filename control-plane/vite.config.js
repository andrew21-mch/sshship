import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            // CSS is imported inside app.js so Tailwind v4 processes it correctly in dev mode.
            // Listing only the JS entry point avoids a separate cross-origin CSS request
            // which Vite 7's stricter CORS defaults would otherwise block.
            input: ['resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        cors: true,
        watch: {
            // vendor/ alone is larger than the inotify watcher limit (ENOSPC).
            ignored: [
                '**/vendor/**',
                '**/storage/**',
                '**/bootstrap/cache/**',
                '**/public/build/**',
            ],
        },
    },
});
