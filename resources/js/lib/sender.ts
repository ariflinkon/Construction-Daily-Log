/*
 * Sends finished drafts: makes the log, uploads the files in parts, then starts the AI or opens the log for writing. Every step can be repeated
 * without making anything twice, so it simply goes on after a lost connection or a closed tab.
 */
import { api, ApiError } from '@/lib/api';
import { type Draft, draft as find, drafts, type Media, mediaOf, onChange, patchDraft, patchMedia, removeDraft } from '@/lib/device';
import type { Log } from '@/types';

export interface Sending {
    /** The draft being sent now. */
    id: string | null;
    done: number;
    total: number;
    /** Waiting for the network or the server. */
    waiting: boolean;
    /** The sign-in has ended. Nothing goes on before the person signs in again. */
    signedOut: boolean;
}

interface Upload {
    id: string;
    part_bytes: number;
    parts: number;
    received: number[];
    status: string;
}

let state: Sending = { id: null, done: 0, total: 0, waiting: false, signedOut: false };
const listeners = new Set<() => void>();
const finished = new Set<(draftId: string, log: Pick<Log, 'id'>, problem: ApiError | null) => void>();
const set = (values: Partial<Sending>) => {
    state = { ...state, ...values };
    listeners.forEach((listener) => listener());
};

export const sending = {
    get: () => state,
    subscribe: (listener: () => void) => {
        listeners.add(listener);

        return () => listeners.delete(listener);
    },
};

/** Tells when a draft has arrived whole. */
export function onArrival(listener: (draftId: string, log: Pick<Log, 'id'>, problem: ApiError | null) => void): () => void {
    finished.add(listener);

    return () => finished.delete(listener);
}

const hex = (hash: ArrayBuffer): string => Array.from(new Uint8Array(hash), (byte) => byte.toString(16).padStart(2, '0')).join('');
const sha256 = async (data: ArrayBuffer): Promise<string> => hex(await crypto.subtle.digest('SHA-256', data));

async function sendFile(logId: string, media: Media, position: number | null, note: (bytes: number) => void): Promise<void> {
    const bytes = await media.blob!.arrayBuffer();
    let upload: Upload | null = null;
    if (media.upload_id) {
        try {
            upload = await api<Upload>('GET', `uploads/${media.upload_id}`);
        } catch (error) {
            // Unfinished uploads are thrown away after some days. Then it starts again.
            if (!(error instanceof ApiError) || !['NOT_FOUND', 'GONE'].includes(error.code)) {
                throw error;
            }
        }
    }
    if (!upload) {
        upload = await api<Upload>('POST', 'uploads', {
            body: {
                log_id: logId,
                kind: media.kind,
                bytes: bytes.byteLength,
                sha256: await sha256(bytes),
                captured_at: media.captured_at,
                position,
            },
        });
        await patchMedia(media.id, { upload_id: upload.id });
    }
    if (upload.status !== 'done') {
        const received = new Set(upload.received);
        note(Math.min(bytes.byteLength, received.size * upload.part_bytes));
        for (let n = 1; n <= upload.parts; n++) {
            if (!received.has(n)) {
                const part = bytes.slice((n - 1) * upload.part_bytes, n * upload.part_bytes);
                await api('PUT', `uploads/${upload.id}/parts/${n}`, { raw: { bytes: part, sha256: await sha256(part) } });
            }
            note(Math.min(bytes.byteLength, n * upload.part_bytes));
        }
        await api('POST', `uploads/${upload.id}/complete`);
    }
    await patchMedia(media.id, { sent: true });
}

async function send(draft: Draft): Promise<void> {
    let logId = draft.log_id;
    if (!logId) {
        const log = await api<Log>('POST', 'logs', {
            key: draft.id,
            body: {
                project_id: draft.project_id,
                date: draft.date,
                shift: draft.shift,
                language: draft.language,
                capture_notes: draft.note.trim() || null,
                carry_forward: draft.carry,
            },
        });
        logId = log.id;
        await patchDraft(draft.id, { log_id: logId });
    }
    const media = (await mediaOf(draft.id)).filter((item) => item.blob);
    const total = media.reduce((sum, item) => sum + item.bytes, 0);
    let before = media.filter((item) => item.sent).reduce((sum, item) => sum + item.bytes, 0);
    set({ done: before, total });
    for (const item of media.filter((one) => !one.sent)) {
        await sendFile(logId, item, draft.more ? null : item.position, (bytes) => set({ done: before + bytes, total }));
        before += item.bytes;
    }
    let problem: ApiError | null = null;
    if (draft.finish !== 'keep') {
        try {
            await api('POST', `logs/${logId}/${draft.finish}`);
        } catch (error) {
            if (!(error instanceof ApiError) || error.passing) {
                throw error;
            }
            // Everything has arrived. Why it did not go on is shown on the log, with the way to write it by hand.
            problem = error.code === 'WRONG_STATE' ? null : error;
        }
    }
    await removeDraft(draft.id);
    finished.forEach((listener) => listener(draft.id, { id: logId! }, problem));
}

let owner: string | null = null;
let busy = false;
let again = false;
let tries = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

async function work(): Promise<void> {
    if (!owner) {
        return;
    }
    if (busy) {
        again = true;

        return;
    }
    busy = true;
    clearTimeout(timer);
    try {
        do {
            again = false;
            for (const { id } of (await drafts(owner)).filter((item) => item.state === 'ready' && !item.error)) {
                // Read again: another tab may have sent or changed it in the meantime.
                const draft = await find(id);
                if (draft?.state !== 'ready' || draft.error) {
                    continue;
                }
                set({ id, waiting: false });
                try {
                    await send(draft);
                    tries = 0;
                } catch (error) {
                    if (!(error instanceof ApiError)) {
                        throw error;
                    }
                    if (error.code === 'WRONG_CHECKSUM' && tries < 3) {
                        tries++;
                        await forget(id);
                        again = true;
                    } else if (error.passing || error.code === 'UNAUTHENTICATED') {
                        throw error;
                    } else {
                        await patchDraft(id, { error: { code: error.code, bn: error.bn, en: error.en, log_id: error.details.log_id } });
                    }
                }
            }
        } while (again);
        set({ id: null, done: 0, total: 0, waiting: false, signedOut: false });
    } catch (error) {
        tries++;
        set({ waiting: true, signedOut: error instanceof ApiError && error.code === 'UNAUTHENTICATED' });
        const wait =
            error instanceof ApiError && error.retryAfter ? error.retryAfter * 1000 : Math.min(60_000, 2000 * 2 ** Math.min(tries, 5));
        timer = setTimeout(start, wait);
    } finally {
        busy = false;
    }
}

/** A damaged upload starts from the beginning. */
async function forget(draftId: string): Promise<void> {
    for (const item of await mediaOf(draftId)) {
        if (!item.sent) {
            await patchMedia(item.id, { upload_id: null });
        }
    }
}

/** One tab sends at a time. The others wait and take over when it closes. */
const start = () => void (navigator.locks ? navigator.locks.request('sitelog-send', work) : work());

/** Starts sending for this person and company, and goes on whenever there is something new or the network is back. */
export function sendFor(who: string): () => void {
    owner = who;
    start();
    const off = onChange(() => !busy && !state.waiting && start());
    const online = () => {
        tries = 0;
        set({ waiting: false });
        start();
    };
    window.addEventListener('online', online);

    return () => {
        off();
        window.removeEventListener('online', online);
        clearTimeout(timer);
        owner = null;
    };
}

/** "Try now", and after a person has solved what was in the way. */
export async function retry(draftId: string, values: Partial<Draft> = {}): Promise<void> {
    tries = 0;
    set({ waiting: false });
    await patchDraft(draftId, { ...values, error: null, state: 'ready' });
    start();
}
