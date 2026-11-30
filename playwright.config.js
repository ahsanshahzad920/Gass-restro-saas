import { defineConfig } from '@playwright/test';

const port = 8123;
const php = process.env.PHP_BINARY ?? 'php';

// Renders the styleguide on its own server, so no other environment can affect the result.
export default defineConfig({
    testDir: 'tests/Browser',
    globalSetup: './tests/Browser/setup.js',
    outputDir: '.local/playwright',
    snapshotPathTemplate: 'tests/Browser/snapshots/{arg}{ext}',
    fullyParallel: false,
    workers: 2,
    retries: 0,
    reporter: [['list']],
    timeout: 60_000,
    expect: { toHaveScreenshot: { maxDiffPixels: 40, threshold: 0.15, animations: 'disabled', caret: 'hide', scale: 'css' } },
    use: {
        baseURL: `http://localhost:${port}`,
        channel: process.env.PLAYWRIGHT_CHANNEL ?? (process.platform === 'win32' ? 'msedge' : undefined),
        viewport: { width: 1280, height: 900 },
        locale: 'en-US',
        timezoneId: 'UTC',
        reducedMotion: 'reduce',
    },
    webServer: {
        command: `${php} -S localhost:${port} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
        // The router script expects to run from the public folder.
        cwd: './public',
        url: `http://localhost:${port}/up`,
        reuseExistingServer: false,
        timeout: 60_000,
        env: {
            APP_ENV: 'local',
            APP_DEBUG: 'true',
            APP_CENTRAL_DOMAIN: 'localhost',
            APP_URL: `http://localhost:${port}`,
            SESSION_DRIVER: 'file',
            CACHE_STORE: 'file',
            QUEUE_CONNECTION: 'sync',
            // A database of its own, filled by tests/Browser/setup.js, so the browser never touches local data.
            DB_DATABASE: 'dinein_test_browser',
            DINEIN_BROWSER_LOGIN: 'true',
            MAIL_MAILER: 'array',
        },
    },
});
