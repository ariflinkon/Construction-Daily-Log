// Changes what the pretend geckox.net says about the person who uses the app, and tells Site Log about it, signed.
//   node clients/tool/stage.mjs <port> new|same [suspended|expired|full|update]
// new    somebody who was never here, the next one to sign in
// full   all places for phones are taken
// update every version of today is too old. Site Log remembers versions for 15 minutes, so its cache is emptied.
import { execFileSync } from 'node:child_process';
import { createHash, createHmac } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const [port, who, ...how] = process.argv.slice(2);
const file = join(tmpdir(), `sitelog-stage-${port}.json`);
const id = who === 'new' || !existsSync(file) ? Date.now() % 1_000_000_000 : JSON.parse(readFileSync(file)).id;
writeFileSync(file, JSON.stringify({ id }));
const now = Math.floor(Date.now() / 1000);
const release = { version: '9.0.0', build: 999999, min_build: 999999, url: 'https://geckox.net/app.apk', notes: {}, sha256: null };
const account = {
    user: { id, name: 'Rakib Hasan', email: `person${id}@example.com`, phone: null, email_verified: true, admin: false, locale: 'en' },
    access: {
        license: `GX-APP-${id}`,
        plan: 'pro',
        plan_name: 'Pro',
        trial: false,
        active: !how.includes('suspended') && !how.includes('expired'),
        status: how.includes('suspended') ? 'suspended' : how.includes('expired') ? 'expired' : 'active',
        starts_at: now - 86400,
        ends_at: how.includes('expired') ? now - 90 * 86400 : now + 20 * 86400,
        grace_until: null,
        entitlements: {
            max_users: 10,
            max_projects: 15,
            ai_logs_month: 300,
            voice_minutes_month: 900,
            trial_ai_logs: 15,
            trial_voice_minutes: 60,
            max_photos_per_log: 30,
            storage_gb: 25,
            max_mobile_devices: 1,
            max_desktop_devices: 2,
            platforms: ['web', 'android', 'ios', 'windows', 'macos'],
            summary_reports: true,
            hide_geckox_mark: false,
        },
    },
    answers: {
        ...(how.includes('full') && {
            devices: [422, { ok: false, error: { code: 'DEVICE_LIMIT_REACHED', active_devices: 1, max_devices: 1 } }],
        }),
        ...(how.includes('update') && { releases: [200, { ok: true, releases: { android: release, ios: release } }] }),
    },
};
const post = async (url, body, headers = {}) => {
    const answer = await fetch(url, {
        method: 'POST',
        body,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...headers },
    });
    if (!answer.ok) {
        throw new Error(`${url}: ${answer.status} ${await answer.text()}`);
    }
};
await post(`http://127.0.0.1:${Number(port) + 1}/test/account`, JSON.stringify(account));
if (how.includes('update')) {
    execFileSync('php', ['artisan', 'cache:clear'], {
        cwd: join(import.meta.dirname, '../..'),
        env: { ...process.env, CACHE_STORE: 'file' },
    });
}
if (who !== 'new') {
    const body = JSON.stringify({ user: id });
    const text = ['site-to-tool', '/site/access-changed', String(now), createHash('sha256').update(body).digest('hex')].join('\n');
    await post(`http://127.0.0.1:${port}/construction-management/site/access-changed`, body, {
        'X-GX-Timestamp': String(now),
        'X-GX-Signature': createHmac('sha256', 'e2e-secret').update(text).digest('hex'),
    });
}
