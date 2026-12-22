/// <reference lib="webworker" />
import { Mp3Encoder } from '@breezystack/lamejs';
import { Resampler } from '@/lib/resample';

/*
 * Encodes speech as MP3, mono, 16 kHz, 32 kbit/s, because the AI does not read what browsers record by themselves.
 * A piece leaves every two seconds, so little is lost when the page dies. The pieces joined are a whole MP3 file.
 */
export type Ask =
    | { do: 'start'; id: string; rate: number }
    | { do: 'sound'; samples: Float32Array }
    | { do: 'cut'; id: string }
    | { do: 'stop' };
export type Tell = { id: string; n: number; data: ArrayBuffer } | { stopped: true };

const PIECE = 8000;
const BLOCK = 1152;
let id = '';
let n = 0;
let encoder = new Mp3Encoder(1, 16_000, 32);
let resampler = new Resampler(48_000);
let ready: Uint8Array[] = [];
let size = 0;

function keep(data: Uint8Array): void {
    if (data.length > 0) {
        ready.push(new Uint8Array(data));
        size += data.length;
    }
}

function hand(): void {
    if (size === 0) {
        return;
    }
    const whole = new Uint8Array(size);
    let at = 0;
    for (const part of ready) {
        whole.set(part, at);
        at += part.length;
    }
    [ready, size] = [[], 0];
    postMessage({ id, n: n++, data: whole.buffer } satisfies Tell, [whole.buffer]);
}

function begin(next: string): void {
    [id, n] = [next, 0];
    encoder = new Mp3Encoder(1, 16_000, 32);
}

function finish(): void {
    keep(encoder.flush());
    hand();
}

addEventListener('message', ({ data: ask }: MessageEvent<Ask>) => {
    if (ask.do === 'start') {
        resampler = new Resampler(ask.rate);
        begin(ask.id);
    } else if (ask.do === 'sound') {
        const samples = resampler.take(ask.samples);
        for (let at = 0; at < samples.length; at += BLOCK) {
            keep(encoder.encodeBuffer(samples.subarray(at, at + BLOCK)));
        }
        if (size >= PIECE) {
            hand();
        }
    } else if (ask.do === 'cut') {
        finish();
        begin(ask.id);
    } else {
        finish();
        postMessage({ stopped: true } satisfies Tell);
    }
});
