import { expect, it } from 'vite-plus/test';
import { cameraTime, withTime } from '@/lib/picture';
import { Resampler } from '@/lib/resample';

const tone = (hertz: number, rate: number, seconds: number) =>
    Float32Array.from({ length: rate * seconds }, (_, n) => Math.sin((2 * Math.PI * hertz * n) / rate) * 0.5);
const loud = (samples: Int16Array) => Math.sqrt(samples.reduce((sum, sample) => sum + (sample / 32_767) ** 2, 0) / samples.length);

it.each([48_000, 44_100, 16_000, 96_000])('turns %i Hz into 16 kHz without gaps between the pieces', (rate) => {
    const resampler = new Resampler(rate);
    const sound = tone(300, rate, 2);
    const parts: number[] = [];
    for (let at = 0; at < sound.length; at += 2048) {
        parts.push(...resampler.take(sound.subarray(at, at + 2048)));
    }
    expect(Math.abs(parts.length - 32_000)).toBeLessThan(5);
    expect(loud(Int16Array.from(parts))).toBeCloseTo(0.5 / Math.SQRT2, 2);
    // A gap would show as a jump.
    expect(Math.max(...parts.slice(1).map((sample, n) => Math.abs(sample - parts[n])))).toBeLessThan(2600);
});

it('puts the camera time into a new JPEG and reads it back', () => {
    const plain = new Uint8Array([0xff, 0xd8, 0xff, 0xdb, 0, 2, 0xff, 0xd9]);
    const stamped = withTime(plain, '2026:12:22 14:30:05');
    expect(cameraTime(stamped.buffer)).toBe('2026:12:22 14:30:05');
    expect(cameraTime(plain.buffer)).toBeNull();
    expect(cameraTime(new ArrayBuffer(3))).toBeNull();
});
