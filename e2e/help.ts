import { deflateSync } from 'node:zlib';
import { expect, type Page, test } from '@playwright/test';
import axe from 'axe-core';

export const port = Number(process.env.E2E_PORT ?? 8123);

/** Faults in the console, and calls that failed without the page expecting it. */
export function watch(page: Page): string[] {
    const problems: string[] = [];
    // Behind a service worker the page only sees "503". This is what the browser itself says about the lost request.
    const lost: string[] = [];
    page.context().on('requestfailed', (request) => lost.push(`${request.url()} ${request.failure()?.errorText}`));
    page.on('console', (message) => {
        // 409 is how Inertia sends the browser to another site, and an offline test loses its network on purpose.
        if (message.type() === 'error' && !/ 409 |ERR_INTERNET_DISCONNECTED|ERR_FAILED/.test(message.text())) {
            problems.push(
                `${message.text()} ${message.location().url} ${lost.filter((one) => one.startsWith(`${message.location().url} `)).join(', ')}`,
            );
        }
    });
    // "Access control checks" on our own address is how Safari's engine reports a question whose page was left.
    const left = new RegExp(`cannot load http://127\\.0\\.0\\.1:${port}/\\S+ due to access control checks`);
    page.on('pageerror', (error) => {
        // The stack, because the message loses what stands before its first colon.
        const text = error.stack ?? error.message;
        if (!left.test(text)) {
            problems.push(text);
        }
    });

    return problems;
}

export const fits = async (page: Page) =>
    expect
        .soft(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), page.url())
        .toBeLessThanOrEqual(0);

export const shot = (page: Page, name: string) =>
    page.screenshot({ path: `storage/e2e-results/shots/${test.info().project.name}-${name}.png`, fullPage: true });

/** Serious accessibility faults, colour contrast included. */
export async function accessible(page: Page) {
    // A button that has just come back to life still fades in, and WebKit was once measured half way. Colours count when they stand still.
    await page.evaluate(() =>
        Promise.allSettled(
            document
                .getAnimations()
                .filter((one) => one.effect?.getComputedTiming().endTime !== Infinity)
                .map((one) => one.finished),
        ),
    );
    // Run as our own script would be: the page's policy stays on.
    await page.evaluate(axe.source);
    const faults = await page.evaluate(async () => {
        const result = await (window as unknown as { axe: typeof axe }).axe.run(document, { runOnly: ['wcag2a', 'wcag2aa'] });

        return result.violations.flatMap((rule) =>
            rule.nodes.map((node) => `${rule.id}: ${node.html.slice(0, 160)} ${node.any[0]?.message ?? ''}`),
        );
    });
    expect.soft(faults, page.url()).toEqual([]);
}

export const plan = (change = {}, limits = {}) => ({
    license: 'GX-E2E-1',
    plan: 'pro',
    plan_name: 'Pro',
    trial: false,
    active: true,
    status: 'active',
    starts_at: now() - 86_400,
    ends_at: now() + 20 * 86_400,
    grace_until: null,
    ...change,
    entitlements: {
        max_users: 10,
        max_projects: 15,
        ai_logs_month: 300,
        voice_minutes_month: 900,
        trial_ai_logs: 15,
        trial_voice_minutes: 60,
        max_photos_per_log: 30,
        storage_gb: 25,
        max_mobile_devices: 10,
        max_desktop_devices: 2,
        platforms: ['web', 'android', 'ios', 'windows', 'macos'],
        summary_reports: true,
        hide_geckox_mark: false,
        ...limits,
    },
});
export const now = () => Math.floor(Date.now() / 1000);
let last = Math.floor(Math.random() * 1e8) * 10;

/** Signs in through the pretend main site, as a new person unless told who. */
export async function signIn(page: Page, name = 'রাকিব হাসান', access: object | null = plan(), id = ++last) {
    const email = `person${id}@example.com`;
    await fetch(`http://127.0.0.1:${port + 1}/test/account`, {
        method: 'POST',
        body: JSON.stringify({ user: { id, name, email, phone: null, email_verified: true, admin: false, locale: 'bn' }, access }),
    });
    await page.goto('login');

    return { id, email };
}

export async function begin(page: Page, project = 'গ্রিন হাউজ ভবন') {
    await page.waitForURL('**/start');
    await page.getByLabel('কোম্পানির নাম').fill('মেসার্স নির্মাণ ট্রেডার্স');
    await page.getByLabel('প্রথম প্রজেক্টের নাম').fill(project);
    await page.getByRole('button', { name: 'সেভ করে শুরু করুন' }).click();
    await page.waitForURL('**/today');
}

/** A PNG of one colour, made here so that no picture of a real site is kept in the repository. */
export function png(width: number, height: number): Buffer {
    const crc = (data: Buffer) => {
        let value = ~0;
        for (const byte of data) {
            value ^= byte;
            for (let n = 0; n < 8; n++) {
                value = (value >>> 1) ^ (value & 1 ? 0xedb88320 : 0);
            }
        }

        return ~value >>> 0;
    };
    const chunk = (name: string, data: Buffer) => {
        const body = Buffer.concat([Buffer.from(name), data]);
        const [length, check] = [Buffer.alloc(4), Buffer.alloc(4)];
        length.writeUInt32BE(data.length);
        check.writeUInt32BE(crc(body));

        return Buffer.concat([length, body, check]);
    };
    const head = Buffer.alloc(13);
    head.writeUInt32BE(width, 0);
    head.writeUInt32BE(height, 4);
    head.set([8, 2], 8);
    const row = Buffer.concat([Buffer.from([0]), Buffer.from(Array.from({ length: width * 3 }, (_, n) => [92, 122, 110][n % 3]))]);

    return Buffer.concat([
        Buffer.from('\x89PNG\r\n\x1a\n', 'latin1'),
        chunk('IHDR', head),
        chunk('IDAT', deflateSync(Buffer.concat(Array(height).fill(row)))),
        chunk('IEND', Buffer.alloc(0)),
    ]);
}

/** A person nobody has met yet. */
export const someone = () => ++last;
