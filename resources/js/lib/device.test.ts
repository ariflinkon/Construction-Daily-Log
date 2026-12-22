import 'fake-indexeddb/auto';
import { beforeEach, expect, it, vi } from 'vite-plus/test';
import { addMedia, addPiece, closeRecording, type Draft, draft, drafts, type Media, mediaOf, removeDraft, saveDraft } from '@/lib/device';

vi.stubGlobal('window', new EventTarget());

const calls: [string, string, any][] = [];
const answers = vi.hoisted(() => ({ next: (_method: string, _path: string, _body: any): any => undefined }));
vi.mock('@/lib/api', () => {
    class ApiError extends Error {
        passing: boolean;
        bn = 'বাংলা';
        en = 'English';
        retryAfter = null;
        constructor(
            public code: string,
            public status: number,
            public details: any = {},
        ) {
            super(code);
            this.passing = status === 0 || status >= 500;
        }
    }

    return {
        ApiError,
        api: async (method: string, path: string, { body, raw }: any = {}) => {
            calls.push([method, path, raw ?? body]);

            return answers.next(method, path, body);
        },
    };
});

const { ApiError } = (await import('@/lib/api')) as any;
const { onArrival, retry, sendFor, sending } = await import('@/lib/sender');

const make = (values: Partial<Draft> = {}): Draft => ({
    id: crypto.randomUUID(),
    owner: 'me:here',
    log_id: null,
    more: false,
    project_id: 'p1',
    project_name: 'Green House',
    date: '2026-12-22',
    shift: 'full_day',
    language: 'bn',
    note: '',
    carry: false,
    finish: 'process',
    state: 'open',
    error: null,
    created_at: new Date().toISOString(),
    ...values,
});
const photo = (draft_id: string, size: number, position = 1): Media => ({
    id: crypto.randomUUID(),
    draft_id,
    kind: 'photo',
    name: 'a.jpg',
    position,
    captured_at: new Date().toISOString(),
    ms: 0,
    bytes: size,
    blob: new Blob([new Uint8Array(size)]),
    upload_id: null,
    sent: false,
});
/** A server that takes files in parts of 10 bytes and remembers them. */
function server(refuse: (method: string, path: string, body: any) => void = () => undefined) {
    const uploads = new Map<string, { id: string; parts: number; received: number[]; status: string; part_bytes: number }>();
    answers.next = (method, path, body) => {
        refuse(method, path, body);
        const [, id, what, n] = path.split('/');
        if (path === 'logs') {
            return { id: 'log-1' };
        }
        if (path === 'uploads') {
            const upload = { id: `u${uploads.size + 1}`, part_bytes: 10, parts: Math.ceil(body.bytes / 10), received: [], status: 'open' };
            uploads.set(upload.id, upload);

            return { ...upload };
        }
        if (path.startsWith('uploads/')) {
            const upload = uploads.get(id)!;
            if (what === 'parts') {
                upload.received.push(Number(n));
            } else if (what === 'complete') {
                upload.status = 'done';
            }

            return { ...upload, received: [...upload.received] };
        }

        return {};
    };

    return uploads;
}
const settled = (check: () => boolean | Promise<boolean>) => vi.waitFor(async () => expect(await check()).toBe(true), { timeout: 8000 });
let stop: (() => void) | undefined;

beforeEach(async () => {
    stop?.();
    calls.length = 0;
    for (const owner of ['me:here', 'other:here']) {
        for (const item of await drafts(owner)) {
            await removeDraft(item.id);
        }
    }
});

it('puts a recording together from its pieces, also after a crash', async () => {
    const item = make();
    await saveDraft(item);
    const voice: Media = { ...photo(item.id, 0), kind: 'voice', blob: null };
    await addMedia(voice);
    await addPiece(voice.id, 1, new Uint8Array([3, 4, 5, 6]).buffer);
    await addPiece(voice.id, 0, new Uint8Array([1, 2, 3, 4]).buffer);
    const whole = await closeRecording(voice.id);
    expect(new Uint8Array(await whole!.blob!.arrayBuffer())).toEqual(new Uint8Array([1, 2, 3, 4, 3, 4, 5, 6]));
    expect(whole!.ms).toBe(2);

    const silent: Media = { ...photo(item.id, 0), kind: 'voice', blob: null };
    await addMedia(silent);
    expect(await closeRecording(silent.id)).toBeNull();
    expect(await mediaOf(item.id)).toHaveLength(1);
});

it('never shows the drafts of another account', async () => {
    await saveDraft(make({ owner: 'other:here' }));
    expect(await drafts('me:here')).toEqual([]);
});

it('sends everything in parts, starts the AI and removes the draft', async () => {
    const item = make({ state: 'ready', note: ' কাল রড আসবে ' });
    await saveDraft(item);
    await addMedia(photo(item.id, 25));
    server();
    const arrived = vi.fn();
    const off = onArrival(arrived);
    stop = sendFor('me:here');
    await settled(() => arrived.mock.calls.length === 1);
    off();
    expect(arrived).toHaveBeenCalledWith(item.id, { id: 'log-1' }, null);
    expect(calls.map(([method, path]) => `${method} ${path}`)).toEqual([
        'POST logs',
        'POST uploads',
        'PUT uploads/u1/parts/1',
        'PUT uploads/u1/parts/2',
        'PUT uploads/u1/parts/3',
        'POST uploads/u1/complete',
        'POST logs/log-1/process',
    ]);
    expect(calls[0][2].capture_notes).toBe('কাল রড আসবে');
    expect(calls[4][2].bytes.byteLength).toBe(5);
    expect(await draft(item.id)).toBeUndefined();
    expect(await mediaOf(item.id)).toEqual([]);
});

it('goes on where it stopped when the network comes back, and repeats no part', async () => {
    const item = make({ state: 'ready' });
    await saveDraft(item);
    await addMedia(photo(item.id, 25));
    let down = true;
    server((_, path) => {
        if (down && path === 'uploads/u1/parts/2') {
            throw new ApiError('NETWORK', 0);
        }
    });
    stop = sendFor('me:here');
    await settled(() => sending.get().waiting);
    expect((await draft(item.id))!.error).toBeNull();
    down = false;
    calls.length = 0;
    await retry(item.id);
    await settled(async () => (await draft(item.id)) === undefined);
    expect(calls.map(([method, path]) => `${method} ${path}`)).toEqual([
        'GET uploads/u1',
        'PUT uploads/u1/parts/2',
        'PUT uploads/u1/parts/3',
        'POST uploads/u1/complete',
        'POST logs/log-1/process',
    ]);
});

it('keeps the files and the reason when the server refuses', async () => {
    const item = make({ state: 'ready' });
    await saveDraft(item);
    await addMedia(photo(item.id, 5));
    server((_, path) => {
        if (path === 'logs') {
            throw new ApiError('LOG_EXISTS', 409, { log_id: 'log-9' });
        }
    });
    stop = sendFor('me:here');
    await settled(async () => (await draft(item.id))?.error?.code === 'LOG_EXISTS');
    expect((await draft(item.id))!.error!.log_id).toBe('log-9');
    expect(await mediaOf(item.id)).toHaveLength(1);

    // "Add to that log"
    calls.length = 0;
    await retry(item.id, { log_id: 'log-9', more: true });
    await settled(async () => (await draft(item.id)) === undefined);
    expect(calls.map(([, path]) => path)).not.toContain('logs');
    expect(calls.at(-1)![1]).toBe('logs/log-9/process');
});

it('waits and loses nothing when the sign-in has ended', async () => {
    const item = make({ state: 'ready' });
    await saveDraft(item);
    server(() => {
        throw new ApiError('UNAUTHENTICATED', 401);
    });
    stop = sendFor('me:here');
    await settled(() => sending.get().signedOut);
    expect((await draft(item.id))!.error).toBeNull();
});

it('delivers the log even when the AI may not start, and says why', async () => {
    const item = make({ state: 'ready', note: 'x' });
    await saveDraft(item);
    server((_, path) => {
        if (path.endsWith('/process')) {
            throw new ApiError('AI_QUOTA_REACHED', 422);
        }
    });
    const arrived = vi.fn();
    const off = onArrival(arrived);
    stop = sendFor('me:here');
    await settled(() => arrived.mock.calls.length === 1);
    off();
    expect(arrived.mock.calls[0][2].code).toBe('AI_QUOTA_REACHED');
    expect(await draft(item.id)).toBeUndefined();
});
