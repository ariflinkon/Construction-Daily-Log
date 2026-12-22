/*
 * What was captured and has not reached the server yet. It is written to the browser's own database at once,
 * so a refresh, a closed tab or a dead battery loses nothing but the last two seconds of sound.
 */

export interface Draft {
    id: string;
    /** Whose it is. Another account on the same phone never sees it. */
    owner: string;
    /** Set when the files belong to a log that the server already has. */
    log_id: string | null;
    /** Files added to a log that already had some. They go to the end. */
    more: boolean;
    project_id: string;
    project_name: string;
    date: string;
    shift: string;
    language: 'bn' | 'en';
    note: string;
    carry: boolean;
    /** What happens after everything is sent. */
    finish: 'process' | 'write' | 'keep';
    state: 'open' | 'ready';
    error: { code: string; bn: string; en: string; log_id?: string } | null;
    created_at: string;
}

export interface Media {
    id: string;
    draft_id: string;
    kind: 'voice' | 'photo';
    name: string;
    position: number;
    captured_at: string;
    ms: number;
    bytes: number;
    /** Null while sound is still being recorded: then the pieces hold it. */
    blob: Blob | null;
    upload_id: string | null;
    sent: boolean;
}

/** As it lies on the device: plain bytes, because Safari does not keep files in a private window. */
type Kept = Omit<Media, 'blob'> & { blob: ArrayBuffer | Blob | null; type?: string };

const keep = async (media: Media): Promise<Kept> => ({
    ...media,
    blob: media.blob && (await media.blob.arrayBuffer()),
    type: media.blob?.type,
});
const wake = ({ type, blob, ...media }: Kept): Media => ({
    ...media,
    // What was kept before this change is still a file.
    blob: blob === null || blob instanceof Blob ? blob : new Blob([blob], { type }),
});

interface Piece {
    media_id: string;
    n: number;
    data: ArrayBuffer;
}

let opened: Promise<IDBDatabase> | null = null;

function open(): Promise<IDBDatabase> {
    opened ??= new Promise((resolve, reject) => {
        const request = indexedDB.open('sitelog', 1);
        request.onupgradeneeded = () => {
            const db = request.result;
            db.createObjectStore('drafts', { keyPath: 'id' });
            db.createObjectStore('media', { keyPath: 'id' }).createIndex('draft_id', 'draft_id');
            db.createObjectStore('pieces', { keyPath: ['media_id', 'n'] });
        };
        request.onsuccess = () => {
            // A newer version of the app in another tab may need to change the database.
            request.result.onversionchange = () => {
                request.result.close();
                opened = null;
            };
            resolve(request.result);
        };
        request.onerror = () => {
            opened = null;
            reject(request.error);
        };
    });

    return opened;
}

const listeners = new Set<() => void>();

/** Calls back when something here changed, in this tab or in another one. */
export function onChange(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

const channel = typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel('sitelog');
const tell = () => listeners.forEach((listener) => listener());
channel?.addEventListener('message', tell);

async function run<T>(stores: string[], mode: IDBTransactionMode, work: (transaction: IDBTransaction) => IDBRequest<T> | void): Promise<T> {
    const db = await open();

    return new Promise((resolve, reject) => {
        // "strict" waits until the data is on the disk, not only in memory.
        const transaction = db.transaction(stores, mode, mode === 'readwrite' ? { durability: 'strict' } : undefined);
        const request = work(transaction);
        transaction.oncomplete = () => resolve(request?.result as T);
        transaction.onerror = transaction.onabort = () => reject(transaction.error);
    });
}

function changed(): void {
    tell();
    channel?.postMessage(1);
}

export async function saveDraft(draft: Draft): Promise<void> {
    await run(['drafts'], 'readwrite', (t) => t.objectStore('drafts').put(draft));
    changed();
}

/** Changes some fields of what is there now. A draft that is gone stays gone. */
async function patch<T extends { id: string }>(store: 'drafts' | 'media', id: string, values: Partial<T>): Promise<void> {
    await run([store], 'readwrite', (t) => {
        const box = t.objectStore(store);
        const request = box.get(id);
        request.onsuccess = () => request.result && box.put({ ...request.result, ...values });
    });
    changed();
}

export const patchDraft = (id: string, values: Partial<Draft>) => patch<Draft>('drafts', id, values);
export const patchMedia = (id: string, values: Partial<Media>) => patch<Media>('media', id, values);

export const draft = (id: string) => run<Draft | undefined>(['drafts'], 'readonly', (t) => t.objectStore('drafts').get(id));

export async function drafts(owner: string): Promise<Draft[]> {
    const all = await run<Draft[]>(['drafts'], 'readonly', (t) => t.objectStore('drafts').getAll());

    return all.filter((item) => item.owner === owner).sort((a, b) => a.created_at.localeCompare(b.created_at));
}

export async function mediaOf(draftId: string): Promise<Media[]> {
    const all = await run<Kept[]>(['media'], 'readonly', (t) => t.objectStore('media').index('draft_id').getAll(draftId));

    return all.map(wake).sort((a, b) => a.position - b.position);
}

export async function addMedia(media: Media): Promise<void> {
    const kept = await keep(media);
    await run(['media'], 'readwrite', (t) => t.objectStore('media').put(kept));
    changed();
}

/** Two seconds of a recording. */
export const addPiece = (media_id: string, n: number, data: ArrayBuffer) =>
    run(['pieces'], 'readwrite', (t) => t.objectStore('pieces').put({ media_id, n, data } satisfies Piece));

const range = (id: string) => IDBKeyRange.bound([id, 0], [id, Infinity]);

/** Puts the pieces of a recording together. Also mends one that a crash cut short. Null when nothing was heard yet. */
export async function closeRecording(id: string): Promise<Media | null> {
    const pieces = await run<Piece[]>(['pieces'], 'readonly', (t) => t.objectStore('pieces').getAll(range(id)));
    const media = await run<Kept | undefined>(['media'], 'readonly', (t) => t.objectStore('media').get(id));
    if (!media || media.blob) {
        return media ? wake(media) : null;
    }
    const blob = new Blob(
        pieces.map((piece) => piece.data),
        { type: 'audio/mpeg' },
    );
    if (blob.size === 0) {
        await removeMedia(id);

        return null;
    }
    // 32 kbit/s: 4 bytes are one millisecond.
    const whole: Media = { ...wake(media), blob, bytes: blob.size, ms: Math.round(blob.size / 4) };
    const kept = await keep(whole);
    await run(['media', 'pieces'], 'readwrite', (t) => {
        t.objectStore('media').put(kept);
        t.objectStore('pieces').delete(range(id));
    });
    changed();

    return whole;
}

export async function removeMedia(id: string): Promise<void> {
    await run(['media', 'pieces'], 'readwrite', (t) => {
        t.objectStore('media').delete(id);
        t.objectStore('pieces').delete(range(id));
    });
    changed();
}

export async function removeDraft(id: string): Promise<void> {
    const media = await mediaOf(id);
    await run(['drafts', 'media', 'pieces'], 'readwrite', (t) => {
        t.objectStore('drafts').delete(id);
        for (const item of media) {
            t.objectStore('media').delete(item.id);
            t.objectStore('pieces').delete(range(item.id));
        }
    });
    changed();
}
