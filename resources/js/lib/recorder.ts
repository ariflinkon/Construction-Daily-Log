import { useCallback, useEffect, useRef, useState } from 'react';
import { addMedia, addPiece, closeRecording, type Media } from '@/lib/device';
import type { Ask, Tell } from '@/worker/mp3';

export type RecorderState = 'idle' | 'starting' | 'recording' | 'paused' | 'saving';
export type Trouble = 'denied' | 'missing' | 'unsupported' | 'interrupted' | 'full' | 'unreadable';

const newVoice = (draft_id: string, position: number, at = new Date()): Media => ({
    id: crypto.randomUUID(),
    draft_id,
    kind: 'voice',
    name: '',
    position,
    captured_at: at.toISOString(),
    ms: 0,
    bytes: 0,
    blob: null,
    upload_id: null,
    sent: false,
});

const encoder = () => new Worker(new URL('../worker/mp3.ts', import.meta.url), { type: 'module' });
const ask = (worker: Worker, message: Ask, move: Transferable[] = []) => worker.postMessage(message, move);

/** Writes what comes out of the encoder to the device, in order, and resolves when all of it is there. */
function store(worker: Worker, broken: () => void): Promise<void> {
    let chain = Promise.resolve();

    return new Promise((resolve, reject) => {
        worker.onmessage = ({ data }: MessageEvent<Tell>) => {
            if ('stopped' in data) {
                chain.then(resolve, reject);
            } else {
                chain = chain.then(async () => {
                    await addPiece(data.id, data.n, data.data);
                });
                chain.catch(broken);
            }
        };
        worker.onerror = () => {
            reject(new Error('encoder'));
            broken();
        };
    });
}

const LOUDEST = 0.35;

/** The microphone. Sound goes to the device while it is recorded, and a new part starts by itself when one is full. */
export function useRecorder(most: number) {
    const [state, setState] = useState<RecorderState>('idle');
    const [ms, setMs] = useState(0);
    const [level, setLevel] = useState(0);
    const [trouble, setTrouble] = useState<Trouble | null>(null);
    const live = useRef<{
        context: AudioContext;
        stream: MediaStream;
        worker: Worker;
        stored: Promise<void>;
        lock?: WakeLockSentinel;
        ids: string[];
        paused: boolean;
        samples: number;
    } | null>(null);

    const stop = useCallback(async (): Promise<void> => {
        const now = live.current;
        if (!now) {
            return;
        }
        live.current = null;
        setState('saving');
        now.stream.getTracks().forEach((track) => track.stop());
        void now.context.close();
        void now.lock?.release();
        ask(now.worker, { do: 'stop' });
        try {
            await now.stored;
        } catch (error) {
            setTrouble(error instanceof Error && error.message === 'encoder' ? 'interrupted' : 'full');
        }
        now.worker.terminate();
        for (const id of now.ids) {
            await closeRecording(id);
        }
        setState('idle');
        setLevel(0);
    }, []);

    const start = useCallback(
        async (draftId: string, position: number): Promise<void> => {
            setTrouble(null);
            if (!navigator.mediaDevices?.getUserMedia || typeof AudioWorkletNode === 'undefined') {
                setTrouble('unsupported');

                return;
            }
            setState('starting');
            let stream: MediaStream | undefined;
            let context: AudioContext | undefined;
            try {
                // Made before the first wait, because Safari allows it only as a direct answer to the tap.
                context = new AudioContext();
                stream = await navigator.mediaDevices.getUserMedia({
                    audio: { channelCount: 1, echoCancellation: false, noiseSuppression: true, autoGainControl: true },
                });
                await context.resume();
                await context.audioWorklet.addModule(new URL('../worker/tap.js', import.meta.url).href);
            } catch (error) {
                stream?.getTracks().forEach((track) => track.stop());
                void context?.close();
                const name = error instanceof DOMException ? error.name : '';
                setTrouble(name === 'NotAllowedError' ? 'denied' : name === 'NotFoundError' ? 'missing' : 'unsupported');
                setState('idle');

                return;
            }
            const worker = encoder();
            const first = newVoice(draftId, position);
            const now = {
                context,
                stream,
                worker,
                ids: [first.id],
                paused: false,
                samples: 0,
                stored: store(worker, () => void stop()),
                lock: undefined as WakeLockSentinel | undefined,
            };
            try {
                await addMedia(first);
            } catch {
                stream.getTracks().forEach((track) => track.stop());
                void context.close();
                worker.terminate();
                setTrouble('full');
                setState('idle');

                return;
            }
            live.current = now;
            ask(worker, { do: 'start', id: first.id, rate: context.sampleRate });
            const tap = new AudioWorkletNode(context, 'tap', { numberOfOutputs: 0 });
            context.createMediaStreamSource(stream).connect(tap);
            tap.port.onmessage = ({ data }: MessageEvent<Float32Array>) => {
                if (now.paused || live.current !== now) {
                    return;
                }
                now.samples += data.length;
                let sum = 0;
                for (const sample of data) {
                    sum += sample * sample;
                }
                setLevel(Math.min(1, Math.sqrt(sum / data.length) / LOUDEST));
                setMs((now.samples / context.sampleRate) * 1000);
                ask(worker, { do: 'sound', samples: data }, [data.buffer]);
                // Just before the limit, so the last frame still fits.
                if (now.samples / context.sampleRate >= now.ids.length * (most - 1)) {
                    const next = newVoice(draftId, position + now.ids.length);
                    now.ids.push(next.id);
                    void addMedia(next);
                    ask(worker, { do: 'cut', id: next.id });
                }
            };
            // A call or another app can take the microphone away.
            stream.getAudioTracks()[0].onended = () => {
                setTrouble('interrupted');
                void stop();
            };
            navigator.wakeLock?.request('screen').then(
                (lock) => (live.current === now ? (now.lock = lock) : void lock.release()),
                () => undefined,
            );
            setMs(0);
            setState('recording');
        },
        [most, stop],
    );

    const pause = useCallback((paused: boolean) => {
        if (live.current) {
            live.current.paused = paused;
            setState(paused ? 'paused' : 'recording');
            setLevel(0);
        }
    }, []);

    useEffect(() => () => void stop(), [stop]);

    return { state, ms, level, trouble, start, stop, pause, setTrouble };
}

/** A file from the phone, a WhatsApp voice note too, goes the same way as the microphone. Long ones become several parts. */
export async function importSound(file: File, draftId: string, position: number, most: number): Promise<Trouble | null> {
    const context = new AudioContext();
    let sound: AudioBuffer;
    try {
        sound = await context.decodeAudioData(await file.arrayBuffer());
    } catch {
        return 'unreadable';
    } finally {
        void context.close();
    }
    const worker = encoder();
    const mono = new Float32Array(sound.length);
    for (let channel = 0; channel < sound.numberOfChannels; channel++) {
        sound.getChannelData(channel).forEach((sample, n) => (mono[n] += sample / sound.numberOfChannels));
    }
    const per = Math.floor((most - 1) * sound.sampleRate);
    const parts = Array.from({ length: Math.max(1, Math.ceil(mono.length / per)) }, (_, n) =>
        newVoice(draftId, position + n, new Date(file.lastModified)),
    );
    try {
        const stored = store(worker, () => undefined);
        for (const [n, part] of parts.entries()) {
            await addMedia({ ...part, name: file.name });
            ask(worker, n === 0 ? { do: 'start', id: part.id, rate: sound.sampleRate } : { do: 'cut', id: part.id });
            for (let at = n * per; at < Math.min(mono.length, (n + 1) * per); at += 65_536) {
                ask(worker, { do: 'sound', samples: mono.slice(at, Math.min(at + 65_536, (n + 1) * per)) });
            }
        }
        ask(worker, { do: 'stop' });
        await stored;
        for (const part of parts) {
            await closeRecording(part.id);
        }
    } catch {
        return 'full';
    } finally {
        worker.terminate();
    }

    return null;
}
