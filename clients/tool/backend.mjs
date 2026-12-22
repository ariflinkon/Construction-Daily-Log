// The real backend for the tests of the apps: PHP's own server with a new database and the pretend AI.
//   node clients/tool/backend.mjs [port] [address the app uses]
// The Android emulator reaches this computer at 10.0.2.2. geckox.net is played by e2e/site.mjs, one port higher.
import { execFileSync, spawn } from 'node:child_process';
import { rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const root = join(import.meta.dirname, '../..');
const port = Number(process.argv[2] ?? 8323);
const host = process.argv[3] ?? '127.0.0.1';
const database = join(root, `storage/apps-${port}.sqlite`);
const env = {
    ...process.env,
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: `http://${host}:${port}`,
    ASSET_URL: `http://${host}:${port}/sitelog`,
    SITELOG_BASE_PATH: 'sitelog',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_TRANSACTION_MODE: 'IMMEDIATE',
    DB_JOURNAL_MODE: 'WAL',
    SESSION_PATH: '/sitelog',
    SESSION_COOKIE: `sitelog_apps_${port}`,
    QUEUE_CONNECTION: 'database',
    CACHE_STORE: 'file',
    MAIL_MAILER: 'array',
    SITELOG_FAKE_AI: 'true',
    // Not Starter, so that the tests also see the app without voice and photos for the AI.
    SITELOG_AI_PLANS: 'trial,pro,business',
    SITELOG_DISK: 'local',
    GECKOX_URL: `http://${host}:${port + 1}`,
    GECKOX_TOOL_SECRET: 'e2e-secret',
    PHP_CLI_SERVER_WORKERS: '4',
};
const php = (...args) => ['php', args, { cwd: root, env, stdio: 'inherit' }];

for (const end of ['', '-wal', '-shm']) {
    rmSync(database + end, { force: true });
}
writeFileSync(database, '');
execFileSync('php', ['artisan', 'migrate', '--force'], { cwd: root, env, stdio: 'ignore' });
execFileSync('php', ['artisan', 'cache:clear'], { cwd: root, env, stdio: 'ignore' });

const running = [
    spawn('node', ['e2e/site.mjs', String(port), host], { cwd: root, stdio: 'inherit' }),
    spawn(...php('artisan', 'queue:work', '--sleep=0.3', '--tries=1', '--quiet')),
    spawn(...php('-q', '-d', 'upload_max_filesize=16M', '-d', 'post_max_size=20M', '-S', `0.0.0.0:${port}`, 'e2e/router.php')),
];
const stop = () => {
    running.forEach((one) => one.kill());
    process.exit();
};
process.on('SIGINT', stop).on('SIGTERM', stop);
