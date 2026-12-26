import { defineConfig } from '@playwright/test';

// Another port, with its own database, lets the phone and the desktop run side by side.
const port = Number(process.env.E2E_PORT ?? 8123);
// The app runs under /construction-management here, as it does on the live server.
const env = {
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: `http://127.0.0.1:${port}`,
    ASSET_URL: `http://127.0.0.1:${port}/construction-management`,
    SITELOG_BASE_PATH: 'construction-management',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: `${import.meta.dirname}/storage/e2e-${port}.sqlite`,
    DB_TRANSACTION_MODE: 'IMMEDIATE',
    DB_JOURNAL_MODE: 'WAL',
    SESSION_PATH: '/construction-management',
    SESSION_COOKIE: `sitelog_e2e_${port}`,
    QUEUE_CONNECTION: 'database',
    CACHE_STORE: 'file',
    MAIL_MAILER: 'array',
    SITELOG_FAKE_AI: 'true',
    // Not Starter, so that the tests also see the app without voice and photos for the AI.
    SITELOG_AI_PLANS: 'trial,pro,business',
    SITELOG_DISK: 'local',
    GECKOX_URL: `http://127.0.0.1:${port + 1}`,
    GECKOX_TOOL_SECRET: 'e2e-secret',
    PHP_CLI_SERVER_WORKERS: '4',
};
Object.assign(process.env, env);

export default defineConfig({
    testDir: 'e2e',
    outputDir: `storage/e2e-results/${port}`,
    workers: 1,
    timeout: 90_000,
    expect: { timeout: 10_000 },
    use: { baseURL: `http://127.0.0.1:${port}/construction-management/`, locale: 'bn-BD', timezoneId: 'Asia/Dhaka', actionTimeout: 10_000 },
    projects: [
        {
            name: 'phone',
            use: {
                viewport: { width: 360, height: 780 },
                hasTouch: true,
                permissions: ['microphone'],
                // A microphone that beeps, and no question about it.
                launchOptions: { args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] },
            },
        },
        {
            name: 'desktop',
            use: {
                viewport: { width: 1280, height: 900 },
                permissions: ['microphone', 'clipboard-read', 'clipboard-write'],
                launchOptions: { args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] },
            },
        },
        // Safari's engine. It has no pretend microphone, so it runs the tests that need none.
        { name: 'webkit', grepInvert: /microphone/, use: { browserName: 'webkit', viewport: { width: 390, height: 844 }, hasTouch: true } },
    ],
    webServer: [
        { reuseExistingServer: !process.env.CI, command: `node e2e/site.mjs ${port}`, url: `http://127.0.0.1:${port + 1}/` },
        {
            // The live host starts work after an answer and from cron. PHP's own server cannot, so a worker runs beside it.
            // Without PHP's JIT compiler, which GitHub turns on and the live host does not: it brings PHP's own server down.
            // PHP's server directly: "artisan serve" leaves its workers running, and then the test run never ends.
            reuseExistingServer: !process.env.CI,
            command: `rm -f storage/e2e-${port}.sqlite* && touch storage/e2e-${port}.sqlite && php artisan migrate:fresh --force && { php artisan queue:work --sleep=0.3 --tries=1 & } && exec php -q -d opcache.jit=disable -d upload_max_filesize=16M -d post_max_size=20M -S 127.0.0.1:${port} e2e/router.php`,
            url: `http://127.0.0.1:${port}/construction-management/up`,
            timeout: 60_000,
            env,
        },
    ],
});
