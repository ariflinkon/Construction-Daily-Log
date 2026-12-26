// The real backend for the tests of the apps: PHP's own server with a new database and the pretend AI.
//   node clients/tool/backend.mjs [port] [address the app uses]
// While storage/apps-<port>.offline exists, every connection is cut: a lost network for the iPhone simulator, which has no
// airplane mode. PHP itself listens two ports higher.
// The Android emulator reaches this computer at 10.0.2.2. geckox.net is played by e2e/site.mjs, one port higher.
import { execFileSync, spawn } from 'node:child_process';
import { existsSync, rmSync, writeFileSync } from 'node:fs';
import { connect, createServer } from 'node:net';
import { join } from 'node:path';

const root = join(import.meta.dirname, '../..');
const port = Number(process.argv[2] ?? 8323);
const host = process.argv[3] ?? '127.0.0.1';
const database = join(root, `storage/apps-${port}.sqlite`);
const offline = join(root, `storage/apps-${port}.offline`);
const env = {
    ...process.env,
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: `http://${host}:${port}`,
    ASSET_URL: `http://${host}:${port}/construction-management`,
    SITELOG_BASE_PATH: 'construction-management',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_TRANSACTION_MODE: 'IMMEDIATE',
    DB_JOURNAL_MODE: 'WAL',
    SESSION_PATH: '/construction-management',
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
rmSync(offline, { force: true });
writeFileSync(database, '');
execFileSync('php', ['artisan', 'migrate', '--force'], { cwd: root, env, stdio: 'ignore' });
execFileSync('php', ['artisan', 'cache:clear'], { cwd: root, env, stdio: 'ignore' });

const running = [
    spawn('node', ['e2e/site.mjs', String(port), host], { cwd: root, stdio: 'inherit' }),
    spawn(...php('artisan', 'queue:work', '--sleep=0.3', '--tries=1', '--quiet')),
    spawn(...php('-q', '-d', 'upload_max_filesize=16M', '-d', 'post_max_size=20M', '-S', `127.0.0.1:${port + 2}`, 'e2e/router.php')),
];
createServer((phone) => {
    if (existsSync(offline)) {
        return phone.destroy();
    }
    // The limits per address must still see who asks.
    const from = phone.remoteAddress;
    const server = connect({ port: port + 2, host: '127.0.0.1', localAddress: from?.startsWith('127.') ? from : undefined });
    phone.on('error', () => server.destroy()).pipe(server);
    server.on('error', () => phone.destroy()).pipe(phone);
}).listen(port, '0.0.0.0');
const stop = () => {
    running.forEach((one) => one.kill());
    process.exit();
};
process.on('SIGINT', stop).on('SIGTERM', stop);
