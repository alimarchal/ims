import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';
import tailwindcss from '@tailwindcss/vite';

// OFFLINE FIRST: no remote font plugin, no CDN. Fonts come from @fontsource packages (bundled by Vite),
// icons from lucide-react. `npm run check:offline` fails the build if anything references a remote host.
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
    },
    build: {
        // keep fonts as files (never inlined as data: URIs in CSS) and split the vendor chunk for caching
        assetsInlineLimit: 0,
        chunkSizeWarningLimit: 900,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
