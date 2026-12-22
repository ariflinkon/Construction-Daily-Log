import { useCallback, useEffect, useRef, useState } from 'react';
import { closeRecording, type Draft, draft as find, drafts, type Media, mediaOf, onChange, patchDraft, saveDraft } from '@/lib/device';

type Seed = Omit<Draft, 'id' | 'created_at' | 'state' | 'error'>;

/** Holds a draft for this tab, so two tabs never write into one. Resolves to the way to let go, or null when it is taken. */
function hold(id: string): Promise<(() => void) | null> {
    if (!navigator.locks) {
        return Promise.resolve(() => undefined);
    }

    return new Promise((resolve) => {
        void navigator.locks.request(`sitelog-draft-${id}`, { ifAvailable: true }, (lock) =>
            lock === null
                ? resolve(null)
                : new Promise<void>((release) => {
                      resolve(release);
                  }),
        );
    });
}

/**
 * The capture that is open in this tab. It is written to the device with the first thing captured, and one that was
 * left unfinished opens again.
 */
export function useCapture(seed: Seed, wanted: string | null) {
    const [draft, setDraft] = useState<Draft | null>(null);
    const [media, setMedia] = useState<Media[]>([]);
    const [resumed, setResumed] = useState(false);
    /** False when this browser refuses to store anything, as some private windows do. */
    const [stores, setStores] = useState(true);
    const fresh = useRef(seed);
    fresh.current = seed;
    const current = useRef<Draft | null>(null);
    const saved = useRef(false);
    const { owner, log_id } = seed;

    useEffect(() => {
        let here = true;
        let release: (() => void) | null = null;
        const begin = async () => {
            let found: Draft | null = null;
            for (const item of (await drafts(owner)).reverse()) {
                if (item.state === 'open' && (wanted ? item.id === wanted : item.log_id === log_id) && (release = await hold(item.id))) {
                    found = item;
                    break;
                }
            }
            for (const item of found ? await mediaOf(found.id) : []) {
                // Recording when the page died.
                if (!item.blob) {
                    await closeRecording(item.id);
                }
            }
            const next = found ?? {
                ...fresh.current,
                id: crypto.randomUUID(),
                state: 'open' as const,
                error: null,
                created_at: new Date().toISOString(),
            };
            release ??= await hold(next.id);
            if (!here) {
                release?.();

                return;
            }
            saved.current = found !== null;
            current.current = next;
            setResumed(found !== null);
            setMedia(await mediaOf(next.id));
            setDraft(next);
        };
        begin().catch(() => {
            setStores(false);
            setDraft({ ...fresh.current, id: crypto.randomUUID(), state: 'open', error: null, created_at: new Date().toISOString() });
        });
        const off = onChange(() => {
            const id = current.current?.id;
            if (id) {
                void mediaOf(id).then((list) => here && current.current?.id === id && setMedia(list));
            }
        });

        return () => {
            here = false;
            release?.();
            off();
        };
    }, [owner, log_id, wanted]);

    /** Writes the draft to the device if it is not there yet, and gives its number. */
    const ensure = useCallback(async (): Promise<string> => {
        const now = current.current!;
        if (!saved.current) {
            await saveDraft(now);
            saved.current = true;
        }

        return now.id;
    }, []);

    const change = useCallback((values: Partial<Draft>): void => {
        if (!current.current) {
            return;
        }
        current.current = { ...current.current, ...values };
        setDraft(current.current);
        if (saved.current) {
            void patchDraft(current.current.id, values);
        } else if (values.note) {
            saved.current = true;
            void saveDraft(current.current);
        }
    }, []);

    /** Hands the draft to the sender. */
    const finish = useCallback(
        async (values: Partial<Draft>): Promise<Draft> => {
            await ensure();
            current.current = { ...current.current!, ...values, state: 'ready' };
            await patchDraft(current.current.id, { ...values, state: 'ready' });

            return (await find(current.current.id)) ?? current.current;
        },
        [ensure],
    );

    return { draft, media, resumed, stores, ensure, change, finish };
}

export type Capture = ReturnType<typeof useCapture>;
