import { expect, type Page, test } from '@playwright/test';
import { accessible, begin, fits, plan, png, shot, signIn, watch } from './help';
import { fill } from './works.data';

const place = async (page: Page) =>
    page.evaluate(async () => {
        const read = async (path: string) => (await (await fetch(`/construction-management/api/v1/${path}`)).json()).data;

        return { site: (await read('projects')).items[0].id as string, me: (await read('company/members')).members[0].id as number };
    });

/** Opens a page, waits until it has loaded its data, and looks for what is wrong with it. */
async function look(page: Page, path: string, name: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await page.waitForLoadState('networkidle');
    await fits(page);
    await shot(page, name);
    await accessible(page);
}

test('every book, report and page of a business in use', async ({ page }) => {
    test.setTimeout(480_000);
    const problems = watch(page);
    await signIn(page, 'রাকিব হাসান', plan({ plan: 'business', plan_name: 'Business' }));
    await begin(page);
    const { site, me } = await place(page);
    const r = await fill(page, site, me);

    await look(page, 'today', 'works-today');
    await look(page, 'overview', 'works-overview');
    await look(page, 'menu', 'works-menu');
    for (const area of ['money', 'people', 'store', 'sub', 'contract', 'schedule', 'quality', 'papers', 'client']) {
        await look(page, `areas/${area}`, `works-area-${area}`);
    }
    await look(page, `projects/${site}`, 'works-project');
    for (const kind of ['expense', 'boq', 'worker', 'letter', 'snag', 'drawing', 'cheque', 'party']) {
        await look(page, `books/${kind}?project_id=${site}`, `works-book-${kind}`);
    }
    for (const kind of ['bill', 'grn', 'attendance', 'checklist', 'measurement', 'sale', 'client_request', 'quote', 'activity']) {
        await look(page, `records/${r[kind].id}`, `works-record-${kind}`);
    }
    for (const name of [
        'profit',
        'cash_forecast',
        's_curve',
        'stock',
        'dues',
        'final_cost',
        'phase_grid',
        'compare',
        'project',
        'handover',
        'todo',
    ]) {
        await look(page, `figures/${name}?project_id=${site}`, `works-figure-${name}`);
    }
    await look(page, `schedule?project_id=${site}`, 'works-schedule');
    await look(page, `attendance?project_id=${site}`, 'works-attendance');
    await look(page, `timeline?project_id=${site}`, 'works-timeline');
    await look(page, 'calculator', 'works-calculator');
    await look(page, `boq/import?project_id=${site}`, 'works-boq-import');
    await look(page, `drawings/${r.drawing.id}`, 'works-drawing');
    await look(page, 'connect', 'works-connect');
    await look(page, 'team', 'works-team');
    await look(page, 'settings', 'works-settings');
    await look(page, 'projects', 'works-projects');

    // The busiest pages once more in English and dark.
    await page.context().addCookies([{ name: 'appearance', value: 'dark', url: new URL('.', page.url()).href }]);
    await page.goto('settings');
    await page.getByLabel('ভাষা', { exact: true }).selectOption('en');
    await page.getByLabel('সংখ্যা', { exact: true }).selectOption('en');
    await page.getByRole('button', { name: 'সেভ করুন' }).first().click();
    await expect(page.getByRole('heading', { name: 'Settings', level: 1 })).toBeVisible();
    for (const [path, name] of [
        ['today', 'today'],
        ['menu', 'menu'],
        ['areas/money', 'area-money'],
        ['overview', 'overview'],
        [`projects/${site}`, 'project'],
        [`schedule?project_id=${site}`, 'schedule'],
        [`attendance?project_id=${site}`, 'attendance'],
        [`figures/s_curve?project_id=${site}`, 's_curve'],
        [`records/${r.bill.id}`, 'bill'],
        ['connect', 'connect'],
    ]) {
        await look(page, path, `works-dark-${name}`);
    }
    expect(problems).toEqual([]);
});

/** One page with a frame and a line, as small as a PDF can be. */
function drawing(): Buffer {
    const content = '20 20 560 380 re S 20 200 m 580 200 l S';
    const parts = [
        '<</Type/Catalog/Pages 2 0 R>>',
        '<</Type/Pages/Kids[3 0 R]/Count 1>>',
        '<</Type/Page/Parent 2 0 R/MediaBox[0 0 600 420]/Contents 4 0 R/Resources<<>>>>',
        `<</Length ${content.length}>>\nstream\n${content}\nendstream`,
    ];
    let text = '%PDF-1.4\n';
    const at = parts.map((part, n) => {
        const start = text.length;
        text += `${n + 1} 0 obj\n${part}\nendobj\n`;

        return start;
    });
    const table = text.length;
    text += `xref\n0 5\n0000000000 65535 f \n${at.map((start) => `${String(start).padStart(10, '0')} 00000 n \n`).join('')}`;

    return Buffer.from(`${text}trailer\n<</Size 5/Root 1 0 R>>\nstartxref\n${table}\n%%EOF\n`);
}

test('the main menus are in front, and any book is found by its name', async ({ page }) => {
    const problems = watch(page);
    await signIn(page, 'রাকিব হাসান', plan({ plan: 'business', plan_name: 'Business' }));
    await begin(page);
    const small = page.viewportSize()!.width < 1024;
    const bar = page.getByRole('navigation', { name: 'মূল মেনু' });
    if (small) {
        await expect(bar.getByRole('link')).toHaveText(['আজ', 'ড্যাশবোর্ড', 'টাকা', 'হাজিরা', 'সব মেনু']);
        await page.getByRole('main').getByRole('link', { name: 'স্টোর', exact: true }).click();
    } else {
        await bar.getByRole('link', { name: 'স্টোর ও কেনাকাটা' }).click();
    }
    await expect(page.getByRole('heading', { name: 'স্টোর ও কেনাকাটা', level: 1 })).toBeVisible();
    // The plus opens the form at once, and the way back leads to the subject.
    await bar.getByRole('link', { name: small ? 'টাকা' : 'টাকা ও হিসাব' }).click();
    await page.getByRole('link', { name: 'নতুন যোগ করুন: খরচ' }).click();
    await expect(page.getByRole('heading', { name: 'খরচ', level: 1 })).toBeVisible();
    await expect(page.getByRole('main').getByRole('link', { name: 'টাকা ও হিসাব' })).toBeVisible();
    await page.goto('menu');
    await page.getByRole('searchbox').fill('চেক');
    await page.getByRole('main').getByRole('link', { name: /^চেক/ }).first().click();
    await expect(page.getByRole('heading', { name: 'চেক', level: 1 })).toBeVisible();
    expect(problems).toEqual([]);
});

test('a day of an owner: money, people, a drawing and a page for the client', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const problems = watch(page);
    await signIn(page, 'রাকিব হাসান', plan({ plan: 'business', plan_name: 'Business' }));
    await begin(page);
    const { site } = await place(page);
    const save = (scope: Page | ReturnType<Page['getByRole']> = page) => scope.getByRole('button', { name: 'সেভ করুন', exact: true });

    // An expense by hand, with an account and a person that did not exist yet.
    await page.goto(`books/expense?project_id=${site}`);
    await page.getByRole('button', { name: 'নতুন যোগ করুন' }).click();
    await save().click();
    await expect(page.getByText('ওপরের লাল লেখাগুলো ঠিক করুন।')).toBeVisible();
    await accessible(page);
    await page.getByLabel(/^টাকা/).fill('২,৫০০');
    await page.getByLabel(/^খাত/).selectOption('transport');
    await page.getByLabel(/^কিসের খরচ/).fill('বালু আনার ভাড়া');
    await page.getByRole('button', { name: /^নতুন যোগ করুন: .*হিসাব/ }).click();
    const quick = page.getByRole('dialog');
    await quick.getByLabel(/^হিসাবের নাম/).fill('সাইটের নগদ টাকা');
    await quick.getByLabel(/^ধরন/).selectOption('cash');
    await save(quick).click();
    await expect(quick).toBeHidden();
    await fits(page);
    await shot(page, 'works-form-expense');
    await save().click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('বালু আনার ভাড়া');
    await expect(page.getByText('৳২,৫০০').first()).toBeVisible();

    // Two workers, and who came today.
    await page.goto(`attendance?project_id=${site}`);
    for (const [name, trade, wage] of [
        ['আব্দুল মালেক', 'রাজমিস্ত্রি', '৮০০'],
        ['সালাম', 'হেলপার', '৬০০'],
    ]) {
        await page.getByRole('button', { name: 'শ্রমিক যোগ করুন' }).click();
        const form = page.getByRole('dialog');
        await form.getByLabel(/^নাম/).fill(name);
        await form.getByLabel(/^কাজের ধরন|^পেশা|^ট্রেড/).fill(trade);
        await form.getByLabel(/মজুরি/).first().fill(wage);
        await save(form).click();
        await expect(form).toBeHidden();
    }
    await page.getByText('আধা দিন', { exact: true }).last().click();
    await save().click();
    await expect(page.getByRole('link', { name: /দেখুন/ })).toBeVisible();
    await expect(page.getByText('৳১,১০০')).toBeVisible();

    // A drawing with a snag on it.
    await page.goto(`books/drawing?project_id=${site}`);
    await page.getByRole('button', { name: 'নতুন যোগ করুন' }).click();
    await page
        .getByLabel(/নম্বর|ড্রয়িং নং/)
        .last()
        .fill('S-101');
    await page.getByLabel(/^নাম|^ড্রয়িংয়ের নাম/).fill('কলাম লেআউট');
    await page.getByLabel(/রিভিশন/).fill('R0');
    await page.getByLabel(/^বিভাগ|^ধরন|^অংশ/).selectOption({ index: 1 });
    await save().click();
    await page.waitForURL(/(records|drawings)\/[0-9a-f-]{36}/);
    await page.goto(page.url().replace('/records/', '/drawings/'));
    await page.locator('input[type=file]').setInputFiles({ name: 's-101.pdf', mimeType: 'application/pdf', buffer: drawing() });
    await page.getByRole('button', { name: 'ড্রয়িংয়ে ত্রুটি বসান' }).click();
    await expect(page.getByText('ড্রয়িং খোলা হচ্ছে')).toBeHidden();
    await page
        .locator('canvas')
        .first()
        .click({ position: { x: 90, y: 60 } });
    const snag = page.getByRole('dialog');
    await snag.getByLabel(/^বিবরণ|^কী ত্রুটি|^ত্রুটি/).fill('কলামে হানিকম্ব');
    await save(snag).click();
    await expect(page.getByRole('heading', { name: 'এই ড্রয়িংয়ের ত্রুটি (১)' })).toBeVisible();
    await fits(page);
    await shot(page, 'works-drawing-pin');
    await accessible(page);

    // A page for the client, opened by somebody without an account.
    await page.goto('connect');
    await page.getByLabel(/^কার জন্য/).fill('সেলিম সাহেব');
    await page.getByLabel(/^পিন/).fill('482913');
    await page.getByLabel(/^প্রজেক্ট/).selectOption(site);
    await page.getByRole('button', { name: 'পেজ বানান' }).click();
    const link = await page.getByLabel(/লিংক তৈরি/).inputValue();
    const client = await (await browser.newContext({ locale: 'bn-BD', viewport: test.info().project.use.viewport })).newPage();
    await client.goto(link);
    await client.getByRole('textbox').fill('482913');
    await client.getByRole('button').first().click();
    await expect(client.getByRole('heading', { level: 1 })).toContainText('গ্রিন হাউজ ভবন');
    await fits(client);
    await shot(client, 'works-portal');
    await accessible(client);
    expect(await client.content()).not.toContain('বালু আনার ভাড়া');
    expect(problems).toEqual([]);
});

test('a won tender, a BOQ from a file, marks on a photo and two photos side by side', async ({ page }) => {
    test.setTimeout(240_000);
    const problems = watch(page);
    await signIn(page, 'রাকিব হাসান', plan({ plan: 'business', plan_name: 'Business' }));
    await begin(page);

    // The link of Tender Match Engine fills in the form, and a person saves it.
    const facts = new URLSearchParams({ new: '1', name_bn: 'বিদ্যালয় ভবন নির্মাণ', client: 'এলজিইডি, বগুড়া', tender: '1045871' });
    await page.goto(`projects?${facts}`);
    const form = page.getByRole('dialog');
    await expect(form.getByLabel(/^ক্লায়েন্ট/)).toHaveValue('এলজিইডি, বগুড়া');
    await fits(page);
    await shot(page, 'works-tender');
    await form.getByRole('button', { name: 'নতুন প্রজেক্ট' }).click();
    await page.waitForURL(/books\/contract/);
    await expect(page.getByLabel(/টেন্ডার/)).toHaveValue('1045871');
    const site = new URL(page.url()).searchParams.get('project_id')!;

    await page.goto(`boq/import?project_id=${site}`);
    const csv =
        'Item No,Description of work,Unit,Quantity,Rate\n1.1,Earth excavation in foundation,m3,"1,250.50",120\n1.2,Sand filling,m3,300,950\n';
    await page.locator('input[type=file]').setInputFiles({ name: 'boq.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
    await expect(page.getByText('২টি আইটেম পাওয়া গেছে')).toBeVisible();
    await fits(page);
    await shot(page, 'works-boq-read');
    await accessible(page);
    await page.getByRole('button', { name: '২টি আইটেম সেভ করুন' }).click();
    await page.waitForURL(/books\/boq/);
    await expect(page.getByText('Sand filling')).toBeVisible();

    // Two photos of a log. One gets a circle.
    await page.goto('logs/new');
    await page
        .getByLabel(/প্রজেক্ট/)
        .first()
        .selectOption(site);
    await page.getByLabel(/লেখা নোট/).fill('আজ মাটি কাটা হয়েছে।');
    for (const name of ['one', 'two']) {
        await page
            .getByLabel('গ্যালারি থেকে')
            .setInputFiles({ name: `${name}.png`, mimeType: 'image/png', buffer: png(name === 'one' ? 1200 : 1300, 800) });
    }
    await page.getByRole('button', { name: 'লগ তৈরি করুন' }).click();
    await page.getByLabel('আমি রাজি').check();
    await page.getByRole('button', { name: 'এগিয়ে যান' }).click();
    await page.waitForURL(/logs\/[0-9a-f-]{36}$/);
    await expect(page.getByRole('button', { name: 'অনুমোদন করুন' })).toBeVisible({ timeout: 40_000 });
    await page.locator('li button:has(img)').first().click();
    await page.getByRole('button', { name: 'ছবিতে দাগ দিন' }).click();
    const sheet = page.locator('dialog canvas, [role=dialog] canvas').first();
    await page.getByRole('button', { name: 'গোল দাগ' }).click();
    await sheet.scrollIntoViewIfNeeded();
    const box = (await sheet.boundingBox())!;
    await page.mouse.move(box.x + box.width * 0.3, box.y + box.height * 0.3);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width * 0.6, box.y + box.height * 0.6, { steps: 5 });
    await page.mouse.up();
    await shot(page, 'works-marks');
    await accessible(page);
    await page.getByRole('dialog').getByRole('button', { name: 'সেভ করুন', exact: true }).click();
    await expect(page.getByRole('button', { name: 'ছবির দাগ বদলান' })).toBeVisible();

    await page.goto(`timeline?project_id=${site}`);
    await expect(page.locator('main img')).toHaveCount(2);
    await shot(page, 'works-timeline-photos');
    await accessible(page);
    expect(problems).toEqual([]);
});
