import inertia from '@inertiajs/vite';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    // Relative addresses let one build run at any path, such as geckox.net/tender.
    base: './',
    plugins: lazyPlugins(() => [
        laravel({ input: ['resources/css/app.css', 'resources/js/app.tsx'], refresh: true }),
        inertia({ ssr: false }),
        react(),
        tailwindcss(),
    ]),
    // The Content Security Policy blocks inlined scripts, and small assets stay readable as files.
    build: { assetsInlineLimit: 0 },
    test: { include: ['resources/js/**/*.test.ts'] },
    lint: { ignorePatterns: ['public/**', 'vendor/**', 'resources/js/worker/**'] },
    fmt: {
        printWidth: 140,
        tabWidth: 4,
        singleQuote: true,
        ignorePatterns: ['**/*.json', '**/*.md', '**/*.yml', 'public/**', 'vendor/**', 'tests/Fixtures/**'],
    },
});
