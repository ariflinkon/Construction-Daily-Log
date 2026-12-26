// Started by tools/stack-test.sh.
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { closeSync, mkdirSync, mkdtempSync, openSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const { APP, PANEL, HUB, KEEP } = process.env;
const { chromium } = createRequire(join(APP, 'package.json'))('@playwright/test');
const port = Number(process.env.STACK_PORT ?? 8420);
const panel = `http://127.0.0.1:${port}`;
const hub = `http://127.0.0.1:${port + 1}`;
const tool = `http://127.0.0.1:${port + 2}/construction-management`;
const dir = mkdtempSync(join(tmpdir(), 'sitelog-stack-'));
const hex = () => randomBytes(32).toString('hex');
const secret = hex();
const running = [];
const wait = (ms) => new Promise((done) => setTimeout(done, ms));

/** The variables of this shell, except those that would change one of the apps. */
const base = Object.fromEntries(
    ['PATH', 'HOME', 'TMPDIR', 'LANG'].filter((name) => process.env[name]).map((name) => [name, process.env[name]]),
);

function serve(name, cwd, address, router, env, root = '.') {
    const log = openSync(join(dir, `${name}.log`), 'a');
    // Without the E, PHP's server hides LARAVEL_STORAGE_PATH and the apps would write into the working copies.
    const args = [
        '-q',
        '-d',
        'variables_order=EGPCS',
        '-d',
        'upload_max_filesize=16M',
        '-d',
        'post_max_size=20M',
        '-S',
        address,
        '-t',
        root,
        router,
    ];
    running.push(spawn('php', args, { cwd, env: { ...base, PHP_CLI_SERVER_WORKERS: '6', ...env }, stdio: ['ignore', log, log] }));
    closeSync(log);
}

/** Each Laravel app keeps its files in a folder of its own, so a working copy stays as it was. */
function laravel(name, cwd, values) {
    const storage = join(dir, name);
    for (const folder of ['app/private', 'logs', 'framework/cache/data', 'framework/sessions', 'framework/views']) {
        mkdirSync(join(storage, folder), { recursive: true });
    }
    const database = join(dir, `${name}.sqlite`);
    writeFileSync(database, '');
    const env = {
        APP_ENV: 'local',
        APP_DEBUG: 'false',
        APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
        BCRYPT_ROUNDS: '4',
        LARAVEL_STORAGE_PATH: storage,
        LOG_CHANNEL: 'single',
        LOG_LEVEL: 'warning',
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: database,
        DB_BUSY_TIMEOUT: '10000',
        DB_JOURNAL_MODE: 'wal',
        SESSION_DRIVER: 'file',
        CACHE_STORE: 'file',
        MAIL_MAILER: 'array',
        ...values,
    };
    const artisan = (...args) =>
        execFileSync('php', ['artisan', ...args], {
            cwd,
            env: { ...base, ...env },
            encoding: 'utf8',
            stdio: ['ignore', 'pipe', 'inherit'],
        });

    return { env, artisan, log: join(storage, 'logs/laravel.log') };
}

let steps = 0;
const step = (text) => console.log(`ok ${++steps}  ${text}`);
const must = (true_, text) => {
    if (!true_) {
        throw new Error(text);
    }
};

async function start() {
    // ---- License Panel
    mkdirSync(join(dir, 'keys'), { mode: 0o700 });
    const config = join(dir, 'panel.php');
    writeFileSync(
        config,
        `<?php return ['db_dsn' => 'sqlite:${dir}/panel.sqlite', 'db_user' => '', 'db_pass' => '', 'app_url' => '${panel}', 'base_path' => '', 'pepper' => '${hex()}', 'key_dir' => '${dir}/keys', 'signing_kid' => 'k1', 'require_https' => false, 'trust_proxy_https' => false, 'display_timezone' => 'Asia/Dhaka', 'mail_from' => ''];`,
    );
    const env = { ...base, GECKOX_CONFIG: config };
    const [key, storeSecret, webhook] = execFileSync('php', [join(APP, 'tools/stack-panel.php'), PANEL, hub], { env, encoding: 'utf8' })
        .trim()
        .split(' ');
    serve('panel', PANEL, `127.0.0.1:${port}`, 'tests/store_router.php', env);

    // ---- Business Hub
    const site = laravel('hub', HUB, {
        APP_URL: hub,
        QUEUE_CONNECTION: 'sync',
        GX_STORE_URL: panel,
        GX_STORE_KEY_ID: key,
        GX_STORE_SECRET: storeSecret,
        GX_WEBHOOK_SECRET: webhook,
        SITELOG_URL: tool,
        SITELOG_TOOL_SECRET: secret,
    });
    site.artisan('geckox:install', '--email=boss@example.com', '--password=Correct-Horse-9', '--no-interaction');
    // As in Admin → Settings → License server.
    site.artisan(
        'tinker',
        '--execute',
        "$s = app(App\\Support\\Settings::class); $s->setGroup('license', ['enabled' => true, 'driver' => 'store'] + $s->group('license'));",
    );
    site.artisan('geckox:sync-catalog');
    serve(
        'hub',
        join(HUB, 'public'),
        `127.0.0.1:${port + 1}`,
        '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
        site.env,
    );

    // ---- Site Log
    const log = laravel('tool', APP, {
        APP_URL: `http://127.0.0.1:${port + 2}`,
        ASSET_URL: tool,
        SITELOG_BASE_PATH: 'construction-management',
        SESSION_PATH: '/construction-management',
        QUEUE_CONNECTION: 'database',
        DB_TRANSACTION_MODE: 'IMMEDIATE',
        GECKOX_URL: hub,
        GECKOX_TOOL_SECRET: secret,
        SITELOG_FAKE_AI: 'true',
        SITELOG_AI_PLANS: 'trial,starter,pro,business',
    });
    log.artisan('migrate', '--force');
    serve('tool', APP, `127.0.0.1:${port + 2}`, 'e2e/router.php', log.env);
    const out = openSync(join(dir, 'worker.log'), 'a');
    running.push(
        spawn('php', ['artisan', 'queue:work', '--sleep=0.3', '--tries=1'], {
            cwd: APP,
            env: { ...base, ...log.env },
            stdio: ['ignore', out, out],
        }),
    );

    for (const address of [`${panel}/admin/login`, `${hub}/login`, `${tool}/up`]) {
        for (let n = 0; ; n++) {
            const answer = await fetch(address).catch(() => null);
            if (answer?.ok) {
                break;
            }
            must(n < 60, `${address} does not start: ${answer?.status}`);
            await wait(250);
        }
    }

    return { site, log };
}

async function stop() {
    for (const child of running.reverse()) {
        child.kill();
    }
    await wait(300);
}

/** Asks again until the answer is what it should become. Webhooks and the queue need a moment. */
async function until(what, ask, seconds = 20) {
    for (const end = Date.now() + seconds * 1000; ; await wait(400)) {
        const answer = await ask().catch(() => false);
        if (answer) {
            return answer;
        }
        must(Date.now() < end, `Not in ${seconds} s: ${what}`);
    }
}

async function customer(browser, { site }) {
    const context = await browser.newContext({ locale: 'bn-BD', viewport: { width: 1280, height: 900 }, acceptDownloads: true });
    const page = await context.newPage();
    pages.push(page);
    page.setDefaultTimeout(20_000);
    const problems = [];
    page.on('pageerror', (error) => problems.push(`${page.url()}: ${error.message}`));
    const button = (name, exact = false) => page.getByRole('button', { name, exact });

    // ---- the trial order on the website
    const early = await page.goto(`${hub}/construction-daily-log`);
    must(early.status() === 404, `The product is not hidden before go-live: ${early.status()}.`);
    site.artisan(
        'tinker',
        '--execute',
        "App\\Models\\Product::where('license_product_code', 'geckox-sitelog')->update(['is_active' => true]);",
    );
    await page.goto(`${hub}/construction-daily-log?lang=bn`);
    const offers = await page.locator('a[href*="/checkout/"]').evaluateAll((links) => [...new Set(links.map((link) => link.href))]);
    must(offers.length === 10, `The page sells ${offers.length} packages instead of a trial and nine others.`);
    await page.goto(offers[0]);
    await page.locator('[name=customer_name]').fill('রাকিব হাসান');
    await page.locator('[name=phone]').fill('01712345678');
    await page.locator('[name=email]').first().fill('rakib@example.com');
    await page.locator('[name=password]').fill('Correct-Horse-9');
    await page.locator('[name=agree]').check();
    await page.locator('form:has([name=customer_name]) button[type=submit]').click();
    await page.waitForURL('**/orders/*');
    step('Trial ordered on the website; the License Panel made the license');

    // ---- one sign-in
    await page.goto(`${hub}/account`);
    await page.getByRole('link', { name: 'অ্যাপ খুলুন' }).first().click();
    await page.waitForURL('**/tools/geckox-sitelog/start');
    await page.getByLabel('কোম্পানির নাম').fill('মেসার্স নির্মাণ ট্রেডার্স');
    await page.getByLabel('প্রথম প্রজেক্টের নাম').fill('গ্রিন হাউজ ভবন');
    await button('সেভ করে শুরু করুন').click();
    await page.waitForURL('**/today');
    await page.goto(`${tool}/plan`);
    await page.getByText('ট্রায়াল').first().waitFor();
    step('Opened from the customer panel and set up there; the tool shows the trial');

    // ---- a log by voice, the draft, the approval
    const log = async () => {
        await page.goto(`${tool}/logs/new`);
        await page.getByLabel(/লেখা নোট/).fill('আজ ৫টি কলামের শাটারিং হয়েছে।');
        await button('রেকর্ড করুন', true).click();
        await wait(2500);
        await button('শেষ').click();
        await button('লগ তৈরি করুন').click();
    };
    await log();
    await page.getByLabel('আমি রাজি').check();
    await button('এগিয়ে যান').click();
    await button('অনুমোদন করুন').waitFor({ timeout: 60_000 });
    const address = page.url();
    step('Recorded with the microphone; the AI draft is ready');
    await button('অনুমোদন করুন').click();
    await page.getByRole('dialog').getByRole('button', { name: 'অনুমোদন করুন' }).click();
    await page.getByRole('link', { name: 'PDF রিপোর্ট' }).click();
    for (const [language, tab] of [
        ['bn', 'বাংলা'],
        ['en', 'ইংরেজি'],
    ]) {
        await button(tab).click();
        const link = page.getByRole('link', { name: 'ডাউনলোড' });
        await page.getByText(`_R1_${language}.pdf`).first().waitFor({ timeout: 60_000 });
        const [file] = await Promise.all([page.waitForEvent('download'), link.click()]);
        must(
            readFileSync(await file.path())
                .subarray(0, 5)
                .toString() === '%PDF-',
            `The ${language} report is not a PDF.`,
        );
    }
    step('Approved; PDF in Bangla and English');

    // ---- the client
    const answer = (path, options = {}) =>
        page.evaluate(
            async ([url, init]) => {
                const token = decodeURIComponent(/XSRF-TOKEN=([^;]*)/.exec(document.cookie)?.[1] ?? '');
                const response = await fetch(url, {
                    ...init,
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-XSRF-TOKEN': token,
                        'Idempotency-Key': crypto.randomUUID(),
                    },
                });

                return { status: response.status, ...(await response.json()) };
            },
            [`${tool}/api/v1/${path}`, options],
        );
    const id = address.split('/').pop();
    const [report] = (await answer(`logs/${id}/reports`)).data.reports.filter((one) => one.language === 'bn');
    const guest = await (await browser.newContext({ locale: 'bn-BD' })).newPage();
    pages.push(guest);
    await guest.goto(report.verify_url);
    await guest.getByText('P01').first().waitFor();
    must(!(await guest.content()).includes('কলামের শাটারিং'), 'The verification page shows what the log says.');
    step('The address in the QR code confirms the report');
    await button('বাংলা').click();
    await button('লিংক শেয়ার').click();
    await page.getByRole('dialog').getByRole('button', { name: 'লিংক বানান' }).click();
    const link = await page.getByRole('dialog').locator('input[readonly]').inputValue();
    await guest.goto(link);
    await guest.getByLabel(/নাম/).first().fill('প্রকৌশলী সেলিম');
    await guest.locator('form button[type=submit]').last().click();
    await guest.getByText('প্রকৌশলী সেলিম').waitFor();
    await until('a notice of the receipt', async () => (await answer('notifications')).data.items.some((one) => one.type === 'receipt'));
    step('The client opened the link without an account and confirmed receipt');

    // ---- from the trial to a paid package
    must((await answer('me')).data.access.trial === true, 'This is not a trial.');
    await page.goto(offers[2]);
    await page.locator('[name=agree]').check();
    await page.locator('[name=payment_method][value=manual]').check();
    await page.locator('[name=manual_sender]').fill('01712345678');
    await page.locator('[name=manual_trx]').fill('TRX12345');
    await page.locator('form:has([name=payment_method]) button.btn-primary[type=submit]').click();
    await page.waitForURL('**/orders/*');
    // What the administrator does with the "Mark paid" button.
    site.artisan(
        'tinker',
        '--execute',
        "app(App\\Services\\OrderFulfillment::class)->markPaid(App\\Models\\Order::latest('id')->first());",
    );
    await page.goto(`${tool}/today`);
    const access = await until('the paid plan in the tool', async () => {
        const { data } = await answer('me');

        return data.access.trial === false && data.access.plan === 'pro' && data.access;
    });
    must(access.usage.ai_logs.used === 0, 'The trial uses up the allowance of the paid plan.');
    step('Paid package bought; the tool knows it at once');

    // ---- the summary of the week
    const day = new Date(Date.now() + 6 * 3600_000).toISOString().slice(0, 10);
    const project = (await answer(`logs/${id}`)).data.project.id;
    const summary = await answer(`projects/${project}/summary-reports`, {
        method: 'POST',
        body: JSON.stringify({ type: 'weekly', from: day, to: day, language: 'bn' }),
    });
    must(summary.status === 201, `The weekly report was refused: ${JSON.stringify(summary.error)}`);
    await until('the weekly PDF', async () => (await answer(`reports/${summary.data.id}`)).data.status === 'ready', 60);
    step('Weekly summary PDF');

    return { page, answer, address, id, log, problems, project };
}

/** The License Panel and the administration of the website, by the same person. */
async function administration(browser, { page, answer, address, id, project }) {
    const context = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const admin = await context.newPage();
    pages.push(admin);
    admin.setDefaultTimeout(20_000);
    await admin.goto(`${panel}/admin/login`);
    await admin.locator('[name=email]').fill('boss@example.com');
    await admin.locator('[name=password]').fill('Correct-Horse-9');
    await admin.getByRole('button', { name: 'Sign in' }).click();
    await admin.waitForURL((url) => !url.pathname.endsWith('/login'));
    const act = async (action) => {
        await admin.goto(`${panel}/admin/licenses/view?id=2`);
        const form = admin.locator(`form:has(input[name=action][value=${action}])`);
        await form.locator('[name=reason]').fill('Stack test');
        await form.locator('button').click();
        await admin.waitForURL('**/admin/licenses/view**');
    };
    const create = () =>
        answer('logs', { method: 'POST', body: JSON.stringify({ project_id: project, date: '2026-01-05', manual: true }) });
    await act('suspend');
    await until('the suspended state in the tool', async () => (await answer('me')).data.access.state === 'suspended');
    const refused = await create();
    must(refused.status === 403 && refused.error.code === 'SUSPENDED', `New work is not refused: ${JSON.stringify(refused)}`);
    await page.goto(address);
    await page.getByRole('link', { name: 'PDF রিপোর্ট' }).waitFor();
    must((await answer(`logs/${id}/reports`)).data.reports.length === 2, 'Old reports cannot be read.');
    step('Suspended in the License Panel; the tool is read-only and old reports stay');
    await act('restore');
    await until('the restored state in the tool', async () => (await answer('me')).data.access.state === 'active');
    must((await create()).status === 201, 'New work is still refused.');
    step('Restored; work goes on');

    await admin.goto(`${hub}/panel/login`);
    await admin.locator('input[type=email]').fill('boss@example.com');
    await admin.locator('input[type=password]').fill('Correct-Horse-9');
    await admin.locator('button[type=submit]').click();
    await admin.waitForURL((url) => url.pathname === '/panel');
    for (const [path, text] of [
        ['site-log', 'AI cost'],
        ['site-log/customers', 'মেসার্স নির্মাণ ট্রেডার্স'],
        ['site-log/ai-log', 'Writing the log'],
        ['site-log/releases', 'No app yet'],
        ['site-log/settings', 'Provider keys'],
    ]) {
        await admin.goto(`${hub}/panel/${path}`);
        await admin.getByText(text).filter({ visible: true }).first().waitFor();
        await admin.screenshot({ path: join(dir, `${path.replace('/', '-')}.png`), fullPage: true });
    }
    step('The administration of the website shows the live numbers of the tool');
}

const pages = [];
let browser;
try {
    const apps = await start();
    step('The three apps are running');
    browser = await chromium.launch({ args: ['--use-fake-ui-for-media-stream', '--use-fake-device-for-media-stream'] });
    const visit = await customer(browser, apps);
    await administration(browser, visit);
    must(visit.problems.length === 0, `Faults in the browser: ${visit.problems.join('; ')}`);
    for (const [name, file] of [
        ['Hub', apps.site.log],
        ['Construction Management', apps.log.log],
    ]) {
        const text = (() => {
            try {
                return readFileSync(file, 'utf8');
            } catch {
                return '';
            }
        })();
        must(!/\.(ERROR|CRITICAL|EMERGENCY):/.test(text), `The log of the ${name} has errors: ${text.slice(0, 1500)}`);
    }
    must(
        !/PHP (Warning|Fatal|Parse|Deprecated|Notice)/.test(readFileSync(join(dir, 'panel.log'), 'utf8')),
        'The log of the License Panel has errors.',
    );
    step('No error in any log');
    console.log(`All ${steps} steps passed.`);
} catch (error) {
    process.exitCode = 1;
    console.error(`FAILED after step ${steps}: ${error.message}`);
    for (const [n, page] of pages.entries()) {
        await page.screenshot({ path: join(dir, `failed-${n}.png`), fullPage: true }).catch(() => {});
        console.error(`  page ${n}: ${page.url()}`);
    }
}
await browser?.close();
if (KEEP) {
    console.log(`${hub}  ${tool}  ${panel}\nFiles: ${dir}. Ctrl+C ends it.`);
    await new Promise((done) => process.once('SIGINT', done));
}
await stop();
if (process.exitCode && !process.env.CI) {
    console.error(`Logs and pictures: ${dir}`);
} else if (!process.env.STACK_KEEP_FILES) {
    rmSync(dir, { recursive: true, force: true });
}
