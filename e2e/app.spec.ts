import { createHash, createHmac, randomUUID } from 'node:crypto';
import { type Browser, expect, type Page, test } from '@playwright/test';
import { accessible, begin, fits, now, plan, png, port, shot, signIn, someone, watch } from './help';

const addPicture = (page: Page) =>
    page.getByLabel('গ্যালারি থেকে').setInputFiles({ name: 'site.png', mimeType: 'image/png', buffer: png(2400, 1600) });
const agree = async (page: Page) => {
    await page.getByLabel('আমি রাজি').check();
    await page.getByRole('button', { name: 'এগিয়ে যান' }).click();
};
/** A written note is enough for a log. */
async function writtenLog(page: Page, consent = true) {
    await page.goto('logs/new');
    await page.getByLabel(/লেখা নোট/).fill('আজ ৫টি কলামের শাটারিং হয়েছে।');
    await page.getByRole('button', { name: 'লগ তৈরি করুন' }).click();
    if (consent) {
        await agree(page);
    }
    await page.waitForURL(/logs\/[0-9a-f-]{36}$/);
    await expect(page.getByRole('button', { name: 'অনুমোদন করুন' })).toBeVisible({ timeout: 40_000 });
}

async function approve(page: Page) {
    await page.getByRole('button', { name: 'অনুমোদন করুন' }).click();
    await page.getByRole('dialog').getByRole('button', { name: 'অনুমোদন করুন' }).click();
    await expect(page.getByRole('link', { name: 'PDF রিপোর্ট' })).toBeVisible();
}

const guest = async (browser: Browser) =>
    (await browser.newContext({ locale: 'bn-BD', viewport: test.info().project.use.viewport })).newPage();

test('from the microphone to a report the client has received', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const problems = watch(page);
    await signIn(page);
    await begin(page);
    await shot(page, 'today-first');

    // Record, pause, go on, stop. Then a second one.
    await page.getByRole('link', { name: 'আজকের লগ তৈরি করুন' }).click();
    await expect(page.getByText('আগে রেকর্ড করুন, ছবি দিন বা কিছু লিখুন।')).toBeVisible();
    await page.getByRole('button', { name: 'রেকর্ড করুন' }).click();
    await expect(page.getByRole('timer')).toHaveText(/০:০[২-৯]/);
    await shot(page, 'recording');
    await accessible(page);
    await page.getByRole('button', { name: 'থামান' }).click();
    await expect(page.getByText('থামানো আছে')).toBeVisible();
    const paused = await page.getByRole('timer').textContent();
    await page.waitForTimeout(1200);
    expect(await page.getByRole('timer').textContent()).toBe(paused);
    await page.getByRole('button', { name: 'চালিয়ে যান' }).click();
    await page.waitForTimeout(1200);
    await page.getByRole('button', { name: 'শেষ' }).click();
    await expect(page.getByRole('listitem').filter({ hasText: 'ভয়েস নোট ১' })).toBeVisible();
    await addPicture(page);
    await expect(page.getByAltText('ছবি ১')).toBeVisible();
    await page.getByLabel(/লেখা নোট/).fill('রড কম পড়তে পারে।');
    await fits(page);
    await accessible(page);
    await shot(page, 'capture');

    // A reload in the middle loses nothing.
    await page.reload();
    await expect(page.getByText('আগের অসমাপ্ত লগ খোলা হয়েছে')).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'ভয়েস নোট ১' })).toBeVisible();
    await expect(page.getByLabel(/লেখা নোট/)).toHaveValue('রড কম পড়তে পারে।');
    await page.getByRole('button', { name: 'লগ তৈরি করুন' }).click();
    await accessible(page);
    await shot(page, 'consent');
    await agree(page);

    // The AI writes the draft, a person checks it.
    await page.waitForURL(/logs\/[0-9a-f-]{36}$/, { timeout: 30_000 });
    await expect(page.getByRole('heading', { name: 'জনবল' })).toBeVisible({ timeout: 60_000 });
    await fits(page);
    await accessible(page);
    await shot(page, 'review');
    const people = page.getByRole('region', { name: 'জনবল' });
    await expect(people).toContainText('রাজমিস্ত্রি');
    await expect(people).toContainText('সংখ্যা: ৮');
    await people.getByRole('button', { name: 'রাজমিস্ত্রি: বদলান' }).click();
    await page.getByLabel('সংখ্যা').fill('৯');
    await accessible(page);
    await shot(page, 'edit-row');
    await page.getByRole('button', { name: 'সেভ করুন' }).click();
    await expect(people).toContainText('সংখ্যা: ৯');
    await page.getByRole('button', { name: 'যন্ত্রপাতি', exact: true }).click();
    await page.getByLabel('নাম').fill('মিক্সার মেশিন');
    await page.getByLabel('অবস্থা').selectOption('working');
    await page.getByRole('dialog').getByRole('button', { name: 'যোগ করুন' }).click();
    await expect(page.getByRole('region', { name: 'যন্ত্রপাতি' })).toContainText('সচল');

    await approve(page);
    await page.getByRole('link', { name: 'PDF রিপোর্ট' }).click();
    await expect(page.getByRole('link', { name: 'ডাউনলোড' })).toBeVisible({ timeout: 60_000 });
    await fits(page);
    await shot(page, 'report');
    const file = await page.request.get((await page.getByRole('link', { name: 'ডাউনলোড' }).getAttribute('href'))!);
    expect((await file.body()).subarray(0, 5).toString()).toBe('%PDF-');

    // The client opens the link without an account and says it arrived.
    await page.getByRole('button', { name: 'লিংক শেয়ার' }).click();
    await page.getByRole('button', { name: 'লিংক বানান' }).click();
    const address = await page.getByLabel('রিপোর্টের লিংক').inputValue();
    await accessible(page);
    await shot(page, 'share');
    const client = await guest(browser);
    await client.goto(address);
    await expect(client.getByRole('heading', { name: 'দৈনিক সাইট রিপোর্ট' })).toBeVisible();
    await accessible(client);
    await fits(client);
    await client.getByLabel(/আপনার নাম/).fill('প্রকৌশলী সেলিম');
    await client.getByRole('button', { name: /প্রাপ্তি স্বীকার/ }).click();
    await expect(client.getByText('ধন্যবাদ।')).toBeVisible();
    await shot(client, 'client');
    await client.context().close();
    await page.getByRole('button', { name: 'বন্ধ করুন', exact: true }).first().click();
    await page.getByRole('button', { name: 'WhatsApp বার্তা' }).click();
    await expect(page.getByLabel('পাঠানোর আগে দেখে নিন')).toHaveValue(/গ্রিন হাউজ ভবন[\s\S]*\/s\//);
    await page.getByRole('dialog').getByRole('button', { name: 'বন্ধ করুন', exact: true }).click();

    // The same report in English.
    await page.getByRole('button', { name: 'ইংরেজি' }).click();
    await expect(page.getByRole('link', { name: 'ডাউনলোড' })).toBeVisible({ timeout: 60_000 });
    await page.goto('notifications');
    await expect(page.getByText('প্রকৌশলী সেলিম')).toBeVisible();
    expect(problems).toEqual([]);
});

test('a log with the microphone and no network at all', async ({ page, context }) => {
    test.setTimeout(150_000);
    const problems = watch(page);
    await signIn(page);
    await begin(page);
    // The page keeps itself for a day without a network.
    await expect
        .poll(() => page.evaluate(async () => (await (await caches.open('sitelog-pages')).keys()).length), { timeout: 20_000 })
        .toBeGreaterThanOrEqual(2);
    await context.setOffline(true);
    await page.goto('logs/new');
    await expect(page.getByText('ইন্টারনেট নেই।')).toBeVisible();
    await page.getByRole('button', { name: 'রেকর্ড করুন' }).click();
    await expect(page.getByRole('timer')).toHaveText(/০:০[৩-৯]/);
    // The browser dies in the middle of the recording.
    await page.goto('about:blank');
    await page.goto('logs/new');
    await expect(page.getByRole('listitem').filter({ hasText: 'ভয়েস নোট ১' })).toBeVisible();
    await addPicture(page);
    await expect(page.getByAltText('ছবি ১')).toBeVisible();
    await page.getByRole('button', { name: 'লগ তৈরি করুন' }).click();
    await expect(page.getByText('সব এই ফোনে নিরাপদে আছে')).toBeVisible();
    await shot(page, 'offline-kept');
    await page.getByRole('link', { name: 'আজকের পাতায় যান' }).click();
    await expect(page.getByRole('region', { name: 'এই ফোনে আছে, এখনো পাঠানো হয়নি' })).toContainText('সংযোগের অপেক্ষায় আছে');
    await context.setOffline(false);
    await expect(page.getByRole('region', { name: 'এই ফোনে আছে, এখনো পাঠানো হয়নি' })).toBeHidden({ timeout: 40_000 });
    await page.reload();
    await page.getByRole('link', { name: /^লগ ১/ }).click();
    // Consent was never given, so everything has arrived and the AI has waited.
    await expect(page.getByAltText('')).toHaveCount(1);
    await expect(page.getByRole('heading', { name: 'ভয়েস নোট ১' })).toBeVisible();
    await page.getByRole('button', { name: 'AI দিয়ে লগ তৈরি করুন' }).click();
    await agree(page);
    await expect(page.getByRole('heading', { name: 'জনবল' })).toBeVisible({ timeout: 60_000 });
    expect(problems.filter((text) => !/net::|Failed to load resource/.test(text))).toEqual([]);
});

test('every page is readable in both languages and both themes', async ({ page }) => {
    test.setTimeout(400_000);
    const problems = watch(page);
    await signIn(page);
    await begin(page);
    await writtenLog(page);
    const log = page.url();
    await approve(page);
    const pages = [
        'today',
        'logs/new',
        'logs/new?no_work=1',
        log,
        `${log}/report`,
        'history',
        'materials',
        'summaries',
        'projects',
        'team',
        'branding',
        'plan',
        'devices',
        'settings',
        'notifications',
        'sample',
        'nothing-here',
    ];
    for (const [language, theme] of [
        ['bn', 'light'],
        ['en', 'dark'],
    ]) {
        await page.context().addCookies([{ name: 'appearance', value: theme, url: `http://127.0.0.1:${port}/construction-management/` }]);
        if (language === 'en') {
            await page.goto('settings');
            await page.getByLabel('ভাষা', { exact: true }).selectOption('en');
            await page.getByLabel('সংখ্যা', { exact: true }).selectOption('en');
            await page.getByRole('button', { name: 'সেভ করুন' }).first().click();
            await expect(page.getByRole('heading', { name: 'Settings', level: 1 })).toBeVisible();
        }
        for (const path of pages) {
            await page.goto(path);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await page.waitForLoadState('networkidle');
            expect(await page.locator('html').getAttribute('lang')).toBe(language);
            await fits(page);
            await accessible(page);
            await shot(page, `${language}-${path.includes('report') ? 'report' : path === log ? 'log' : path.replace(/\W/g, '-')}`);
            if (language === 'en' && !['sample'].includes(path) && path !== log && !path.includes('report')) {
                // Names people typed stay as they are. The app's own words must not be Bangla.
                const words = await page.locator('h1, h2, button, th, dt').allTextContents();
                expect
                    .soft(
                        words.filter((text) => /[\u0980-\u09ff]/.test(text) && !/বাংলা|নির্মাণ|রাকিব|গ্রিন/.test(text)),
                        path,
                    )
                    .toEqual([]);
            }
        }
    }
    expect(problems.filter((text) => !/404/.test(text))).toEqual([]);
});

test('an engineer sends, the owner returns and approves', async ({ page, browser }) => {
    test.setTimeout(200_000);
    const problems = watch(page);
    await signIn(page);
    await begin(page);
    await page.goto('team');
    const engineer = someone();
    await page.getByLabel('ইমেইল').fill(`person${engineer}@example.com`);
    await page.getByRole('button', { name: 'লিংক তৈরি করুন' }).click();
    const link = await page.getByLabel('আমন্ত্রণের লিংক').inputValue();

    const site = await guest(browser);
    await signIn(site, 'সাইট ইঞ্জিনিয়ার করিম', null, engineer);
    await site.waitForURL('**/start');
    await expect(site.getByRole('heading', { name: 'আগে একটি প্যাকেজ নিন' })).toBeVisible();
    await site.goto(link);
    await accessible(site);
    await site.getByRole('button', { name: 'যোগ দিন' }).click();
    await site.waitForURL('**/today');
    await expect(site.getByText('আপনাকে কোনো প্রজেক্টে যুক্ত করা হয়নি')).toBeVisible();

    await page.goto('projects');
    await page.getByRole('button', { name: /^বদলান/ }).click();
    await page.getByLabel(/সাইট ইঞ্জিনিয়ার করিম/).check();
    await page.getByRole('button', { name: 'তালিকা সেভ করুন' }).click();
    await expect(page.getByText('১ জন যুক্ত')).toBeVisible();

    await site.goto('logs/new');
    await site.getByLabel(/লেখা নোট/).fill('আজ ৫টি কলামের শাটারিং হয়েছে।');
    await site.getByRole('button', { name: 'লগ তৈরি করুন' }).click();
    await agree(site);
    await site.getByRole('button', { name: 'অনুমোদনের জন্য পাঠান' }).click({ timeout: 40_000 });
    await expect(site.getByText('অনুমোদনের জন্য পাঠিয়েছেন')).toBeVisible();
    await expect(site.getByRole('button', { name: 'অনুমোদন করুন' })).toHaveCount(0);

    await page.goto('today');
    await page
        .getByRole('region')
        .or(page.locator('section'))
        .filter({ hasText: 'আপনার অনুমোদনের অপেক্ষায়' })
        .getByRole('link')
        .first()
        .click();
    await page.getByRole('button', { name: 'ফেরত দিন' }).click();
    await page.getByLabel('কী ঠিক করতে হবে').fill('কলামের নম্বর লিখুন');
    await page.getByRole('dialog').getByRole('button', { name: 'ফেরত দিন' }).click();
    // The dialog has the same words in it until the server has answered.
    await expect(page.getByRole('dialog')).toHaveCount(0);
    await expect(page.getByText('কলামের নম্বর লিখুন')).toBeVisible();

    await site.reload();
    await expect(site.getByText('কলামের নম্বর লিখুন')).toBeVisible();
    await site.getByRole('button', { name: 'অনুমোদনের জন্য পাঠান' }).click();
    await expect(site.getByText('অনুমোদনের জন্য পাঠিয়েছেন')).toBeVisible();
    await page.reload();
    await approve(page);
    await site.context().close();
    expect(problems).toEqual([]);
});

test('a customer whose plan has ended keeps reading and downloading', async ({ page }) => {
    test.setTimeout(150_000);
    const { id } = await signIn(page);
    await begin(page);
    await writtenLog(page);
    const log = page.url();
    await approve(page);
    await page.context().clearCookies();
    await signIn(page, 'রাকিব হাসান', plan({ active: false, status: 'expired', ends_at: now() - 86_400 }), id);
    await page.waitForURL('**/today');
    await expect(page.getByText('প্ল্যানের মেয়াদ শেষ, তাই নতুন লগ যোগ করা যাবে না।')).toBeVisible();
    await expect(page.getByRole('link', { name: 'আজকের লগ তৈরি করুন' })).toHaveCount(0);
    await page.goto(log);
    await expect(page.getByRole('button', { name: 'আবার খুলুন' })).toHaveCount(0);
    await page.getByRole('link', { name: 'PDF রিপোর্ট' }).click();
    await expect(page.getByRole('link', { name: 'ডাউনলোড' })).toBeVisible({ timeout: 60_000 });
    await page.goto('settings');
    await page.getByRole('button', { name: 'এক্সপোর্ট তৈরি করুন' }).click();
    await expect(page.getByRole('link', { name: /data\.zip/ })).toBeVisible({ timeout: 60_000 });
});

/** What the administrator chooses at geckox.net/panel, with a call signed as the main site signs it. */
async function choose(settings: object) {
    const path = '/site/admin/settings/save';
    const body = JSON.stringify({ admin: 1, reason: 'e2e', request: randomUUID(), settings });
    const time = String(now());
    const text = ['site-to-tool', path, time, createHash('sha256').update(body).digest('hex')].join('\n');
    const answer = await fetch(`http://127.0.0.1:${port}/construction-management${path}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-GX-Timestamp': time,
            'X-GX-Signature': createHmac('sha256', 'e2e-secret').update(text).digest('hex'),
        },
        body,
    });
    expect(answer.status).toBe(200);
}

test('a package without voice and photo AI', async ({ page }) => {
    test.setTimeout(180_000);
    const problems = watch(page);
    await signIn(page, 'রাকিব হাসান', plan({ plan: 'starter', plan_name: 'Starter' }));
    await begin(page);

    // The typed note may become a draft. Nothing offers to record.
    await page.goto('logs/new');
    await expect(page.getByRole('button', { name: 'রেকর্ড করুন' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'AI দিয়ে খসড়া করুন' })).toBeDisabled();
    await page.getByLabel(/লেখা নোট/).fill('আজ ৫টি কলামের শাটারিং হয়েছে।');
    await fits(page);
    await accessible(page);
    await shot(page, 'capture-text');
    await page.getByRole('button', { name: 'AI দিয়ে খসড়া করুন' }).click();
    await agree(page);
    await page.waitForURL(/logs\/[0-9a-f-]{36}$/);
    await expect(page.getByRole('button', { name: 'অনুমোদন করুন' })).toBeVisible({ timeout: 40_000 });

    // With the AI off altogether, the log is written by hand and keeps the photo and the note.
    await choose({ ai_text: false });
    try {
        await page.goto(`logs/new`);
        await page.getByLabel('শিফট').selectOption('night');
        await expect(page.getByText('AI')).toHaveCount(0);
        await page.getByLabel(/লেখা নোট/).fill('রাতে কিউরিং চলেছে।');
        await addPicture(page);
        await expect(page.getByAltText('ছবি ১')).toBeVisible();
        await accessible(page);
        await shot(page, 'capture-hand');
        await page.getByRole('button', { name: 'হাতে লিখে লগ তৈরি করুন' }).click();
        await page.waitForURL(/logs\/[0-9a-f-]{36}$/, { timeout: 30_000 });
        // Once as the summary, once as the note itself.
        await expect(page.getByText('রাতে কিউরিং চলেছে।')).toHaveCount(2);
        await page.getByRole('button', { name: 'জনবল', exact: true }).click();
        await page.getByLabel('পেশা').fill('রাজমিস্ত্রি');
        await page.getByLabel('সংখ্যা').fill('৪');
        await page.getByRole('dialog').getByRole('button', { name: 'যোগ করুন' }).click();
        await expect(page.getByRole('region', { name: 'জনবল' })).toContainText('সংখ্যা: ৪');
        await expect(page.getByText('AI')).toHaveCount(0);
        await fits(page);
        await accessible(page);
        await shot(page, 'review-hand');
        await approve(page);
        await page.getByRole('link', { name: 'PDF রিপোর্ট' }).click();
        await expect(page.getByRole('link', { name: 'ডাউনলোড' })).toBeVisible({ timeout: 60_000 });
        // Who once agreed can still take it back.
        await page.goto('settings');
        await page.getByRole('button', { name: 'অনুমতি তুলে নিন' }).click();
        await expect(page.getByText('AI')).toHaveCount(0);
        for (const address of ['plan', 'settings', 'projects', 'today']) {
            await page.goto(address);
            await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
            await expect(page.getByText('AI'), address).toHaveCount(0);
        }
    } finally {
        await choose({ ai_text: true });
    }
    expect(problems).toEqual([]);
});

test('the address from before the move leads to the new one, also without a network', async ({ page, context }) => {
    test.skip(test.info().project.name === 'webkit', 'WebKit has no service worker in tests');
    const old = `http://127.0.0.1:${port}/sitelog`;
    await signIn(page);
    await begin(page);
    await page.goto(`${old}/history?status=approved`);
    await expect(page).toHaveURL(/\/construction-management\/history\?status=approved$/);

    // A phone that kept the app before the move has a worker at the old address.
    await page.goto('today');
    await page.evaluate(async () => {
        const worker = await navigator.serviceWorker.register('/sitelog/worker.js', { scope: '/sitelog/' });
        while (worker.active?.state !== 'activated') {
            await new Promise((done) => setTimeout(done, 50));
        }
    });
    // The new-log page is kept a moment after today.
    const kept = `http://127.0.0.1:${port}/construction-management/logs/new`;
    await expect
        .poll(() => page.evaluate(async (url) => !!(await (await caches.open('sitelog-pages')).match(url)), kept), { timeout: 20_000 })
        .toBe(true);
    await context.setOffline(true);
    await page.goto(`${old}/logs/new`);
    await expect(page).toHaveURL(/\/construction-management\/logs\/new$/);
    await expect(page.getByLabel(/লেখা নোট/)).toBeVisible();
    await context.setOffline(false);
});
