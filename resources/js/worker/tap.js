// Runs beside the sound card and hands the samples over in larger pieces.
class Tap extends AudioWorkletProcessor {
    constructor() {
        super();
        this.block = new Float32Array(4096);
        this.at = 0;
    }

    process([input]) {
        const channel = input[0];
        if (channel) {
            for (let n = 0; n < channel.length; n++) {
                this.block[this.at++] = channel[n];
                if (this.at === this.block.length) {
                    this.port.postMessage(this.block, [this.block.buffer]);
                    this.block = new Float32Array(4096);
                    this.at = 0;
                }
            }
        }

        return true;
    }
}

registerProcessor('tap', Tap);
