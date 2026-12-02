import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { existsSync, readdirSync } from 'node:fs';

// One entry per website theme: every resources/themes/{key}/assets/theme.{css,js} that exists.
// A new theme folder is picked up without touching this file.
const themes = readdirSync('resources/themes', { withFileTypes: true })
    .filter((d) => d.isDirectory())
    .flatMap((d) => ['css', 'js'].map((ext) => `resources/themes/${d.name}/assets/theme.${ext}`))
    .filter((file) => existsSync(file));

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/dashboard.js', 'resources/css/filament/theme.css', 'resources/css/styleguide.css', 'resources/js/styleguide.js', 'resources/css/landing.css', ...themes],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**', '**/.local/**'],
        },
    },
});
