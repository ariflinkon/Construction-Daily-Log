/** Turns samples of any rate into 16 kHz. Every new sample is the average of the old ones it covers, which also keeps high tones out. */
export class Resampler {
    private rest = new Float32Array(0);
    private at = 0;
    private readonly step: number;

    constructor(rate: number) {
        this.step = rate / 16_000;
    }

    take(samples: Float32Array): Int16Array {
        const all = new Float32Array(this.rest.length + samples.length);
        all.set(this.rest);
        all.set(samples, this.rest.length);
        const count = Math.max(0, Math.floor((all.length - 1 - this.at) / this.step));
        const out = new Int16Array(count);
        for (let n = 0; n < count; n++) {
            const from = Math.floor(this.at);
            const to = Math.max(from + 1, Math.floor(this.at + this.step));
            let sum = 0;
            for (let i = from; i < to; i++) {
                sum += all[i];
            }
            out[n] = Math.max(-1, Math.min(1, sum / (to - from))) * 32_767;
            this.at += this.step;
        }
        const used = Math.floor(this.at);
        this.rest = all.slice(used);
        this.at -= used;

        return out;
    }
}
