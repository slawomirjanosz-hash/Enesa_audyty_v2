import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { cpSync } from 'node:fs';
import { resolve } from 'node:path';

export default defineConfig({
    plugins: [
        {
            name: 'local-pdf-resources',
            closeBundle() {
                for (const directory of ['cmaps', 'standard_fonts', 'wasm', 'iccs']) {
                    cpSync(resolve('node_modules/pdfjs-dist', directory), resolve('public/build/pdfjs', directory), {recursive: true});
                }
            },
        },
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/pdf-library.js'],
            refresh: true,
        }),
    ],
});
