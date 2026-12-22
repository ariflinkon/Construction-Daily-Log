import { addMedia, type Media } from '@/lib/device';

/** Large enough for the report, small enough for a weak connection. */
const LONGEST = 1920;

/** The time the camera wrote into a JPEG, as "2026:12:20 09:15:30". */
export function cameraTime(bytes: ArrayBuffer): string | null {
    const view = new DataView(bytes);
    if (view.byteLength < 4 || view.getUint16(0) !== 0xffd8) {
        return null;
    }
    try {
        for (let at = 2; view.getUint8(at) === 0xff && view.getUint8(at + 1) !== 0xda; at += 2 + view.getUint16(at + 2)) {
            if (view.getUint8(at + 1) === 0xe1 && view.getUint32(at + 4) === 0x45786966) {
                const base = at + 10;
                const little = view.getUint16(base) === 0x4949;
                const find = (folder: number, tag: number): number | null => {
                    for (let n = 0; n < view.getUint16(folder, little); n++) {
                        const entry = folder + 2 + n * 12;
                        if (view.getUint16(entry, little) === tag) {
                            return base + view.getUint32(entry + 8, little);
                        }
                    }

                    return null;
                };
                const details = find(base + view.getUint32(base + 4, little), 0x8769);
                const taken = details === null ? null : find(details, 0x9003);
                const text = taken === null ? '' : String.fromCharCode(...new Uint8Array(bytes, taken, 19));

                return /^\d{4}(:\d\d){2} \d\d(:\d\d){2}$/.test(text) && !text.startsWith('0000') ? text : null;
            }
        }
    } catch {
        // A cut or strange header has no time.
    }

    return null;
}

/** Puts only the camera's time back into a JPEG. The place where the photo was taken never leaves the phone. */
export function withTime(jpeg: Uint8Array, taken: string): Uint8Array<ArrayBuffer> {
    const head = new Uint8Array(4 + 6 + 8 + 18 + 18 + 20);
    const view = new DataView(head.buffer);
    view.setUint16(0, 0xffe1);
    view.setUint16(2, head.length - 2);
    head.set(new TextEncoder().encode('Exif\0\0'), 4);
    const base = 10;
    view.setUint32(base, 0x4d4d002a);
    view.setUint32(base + 4, 8);
    // One entry that points to the details, which hold one entry that points to the text.
    view.setUint16(base + 8, 1);
    view.setUint32(base + 10, 0x87690004);
    view.setUint32(base + 14, 1);
    view.setUint32(base + 18, 26);
    view.setUint16(base + 26, 1);
    view.setUint32(base + 28, 0x90030002);
    view.setUint32(base + 32, 20);
    view.setUint32(base + 36, 44);
    head.set(new TextEncoder().encode(`${taken}\0`), base + 44);
    const whole = new Uint8Array(jpeg.length + head.length);
    whole.set(jpeg.subarray(0, 2));
    whole.set(head, 2);
    whole.set(jpeg.subarray(2), 2 + head.length);

    return whole;
}

async function smaller(file: File): Promise<Blob> {
    const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
    const scale = Math.min(1, LONGEST / Math.max(image.width, image.height));
    const canvas = document.createElement('canvas');
    [canvas.width, canvas.height] = [Math.round(image.width * scale), Math.round(image.height * scale)];
    const context = canvas.getContext('2d')!;
    // A PNG may have see-through parts, which would turn black.
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(image, 0, 0, canvas.width, canvas.height);
    image.close();
    const jpeg = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.84));
    if (!jpeg) {
        throw new Error('canvas');
    }
    const taken = cameraTime(await file.slice(0, 262_144).arrayBuffer());

    return taken ? new Blob([withTime(new Uint8Array(await jpeg.arrayBuffer()), taken)], { type: 'image/jpeg' }) : jpeg;
}

/** Null when the file is no picture this phone can read. */
export async function addPhoto(file: File, draftId: string, position: number): Promise<Media | null> {
    let blob: Blob;
    try {
        blob = await smaller(file);
    } catch {
        return null;
    }
    const media: Media = {
        id: crypto.randomUUID(),
        draft_id: draftId,
        kind: 'photo',
        name: file.name,
        position,
        captured_at: new Date(file.lastModified || Date.now()).toISOString(),
        ms: 0,
        bytes: blob.size,
        blob,
        upload_id: null,
        sent: false,
    };
    await addMedia(media);

    return media;
}
