import { ArrowDown, ArrowUp, Camera, FileAudio, Image, Mic, Pause, Play, Square, Trash2 } from 'lucide-react';
import { type ChangeEvent, type ReactNode, useEffect, useMemo, useState } from 'react';
import { Button, Notice } from '@/components/ui';
import type { Capture } from '@/lib/capture';
import { type Media, patchMedia, removeMedia } from '@/lib/device';
import { useText } from '@/lib/i18n';
import { addPhoto } from '@/lib/picture';
import { importSound, type Trouble, useRecorder } from '@/lib/recorder';

/** An address for a file on this device, given back when it is no longer shown. */
function useAddress(blob: Blob | null): string | undefined {
    const [address, setAddress] = useState<string>();
    useEffect(() => {
        if (!blob) {
            return;
        }
        const next = URL.createObjectURL(blob);
        setAddress(next);

        return () => URL.revokeObjectURL(next);
    }, [blob]);

    return address;
}

const small = 'inline-flex size-12 shrink-0 items-center justify-center rounded-lg hover:bg-sunk disabled:opacity-40';

function Voice({ media, n }: { media: Media; n: number }) {
    const { t, clock } = useText();
    const address = useAddress(media.blob);

    return (
        <li className="py-2">
            <div className="flex items-center gap-3">
                <span className="min-w-0 flex-1 truncate font-medium">
                    {media.name || t('capture.voice_n', { n })} <span className="font-normal text-soft">{clock(media.ms)}</span>
                </span>
                <button
                    type="button"
                    className={small}
                    aria-label={t('capture.delete_voice', { n })}
                    onClick={() => void removeMedia(media.id)}
                >
                    <Trash2 className="size-5" aria-hidden />
                </button>
            </div>
            {address && (
                <audio
                    controls
                    preload="metadata"
                    src={address}
                    className="h-12 w-full max-w-xl"
                    aria-label={t('capture.voice_n', { n })}
                />
            )}
        </li>
    );
}

function Shot({ media, n, count, move }: { media: Media; n: number; count: number; move: (by: -1 | 1) => void }) {
    const { t } = useText();
    const address = useAddress(media.blob);

    return (
        <li className="overflow-hidden rounded-xl border border-line">
            {address && <img src={address} alt={t('capture.photo_n', { n })} className="aspect-4/3 w-full bg-sunk object-cover" />}
            <div className="flex items-center justify-between">
                <button
                    type="button"
                    className={small}
                    disabled={n === 1}
                    aria-label={t('capture.photo_up', { n })}
                    onClick={() => move(-1)}
                >
                    <ArrowUp className="size-5" aria-hidden />
                </button>
                <button
                    type="button"
                    className={small}
                    disabled={n === count}
                    aria-label={t('capture.photo_down', { n })}
                    onClick={() => move(1)}
                >
                    <ArrowDown className="size-5" aria-hidden />
                </button>
                <button
                    type="button"
                    className={small}
                    aria-label={t('capture.delete_photo', { n })}
                    onClick={() => void removeMedia(media.id)}
                >
                    <Trash2 className="size-5" aria-hidden />
                </button>
            </div>
        </li>
    );
}

function Pick({
    icon: Icon,
    label,
    accept,
    onFiles,
    camera,
    disabled,
}: {
    icon: typeof Camera;
    label: string;
    accept: string;
    onFiles: (files: File[]) => void;
    camera?: boolean;
    disabled?: boolean;
}) {
    return (
        <label className="relative inline-flex min-h-12 flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl border border-edge bg-sheet px-4 py-2 text-center font-semibold hover:bg-sunk has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-teal has-disabled:opacity-55">
            <Icon className="size-5 shrink-0" aria-hidden />
            {label}
            <input
                type="file"
                className="absolute inset-0 cursor-pointer opacity-0"
                accept={accept}
                multiple={!camera}
                capture={camera ? 'environment' : undefined}
                disabled={disabled}
                onChange={(event: ChangeEvent<HTMLInputElement>) => {
                    const files = Array.from(event.target.files ?? []);
                    // The same file may be chosen again after it was deleted.
                    event.target.value = '';
                    onFiles(files);
                }}
            />
        </label>
    );
}

interface Props {
    capture: Capture;
    limits: { voice_seconds: number; photos: number | null };
    /** Photos and voice notes the log already has. */
    before?: { photos: number };
    /** Whether recordings are of any use, because the AI hears them. */
    voice: boolean;
    /** Tells the page not to finish while the microphone is on. */
    onBusy: (busy: boolean) => void;
    children?: ReactNode;
}

/** Record, photograph, write. Everything is on the phone the moment it exists. */
export function CapturePad({ capture, limits, before, voice, onBusy, children }: Props) {
    const { t, clock } = useText();
    const { draft, media, ensure, change, stores } = capture;
    const recorder = useRecorder(limits.voice_seconds);
    const [reading, setReading] = useState(false);
    const [unread, setUnread] = useState<string[]>([]);
    const voices = useMemo(() => media.filter((item) => item.kind === 'voice' && item.blob), [media]);
    const photos = useMemo(() => media.filter((item) => item.kind === 'photo'), [media]);
    const on = recorder.state === 'recording' || recorder.state === 'paused';
    const busy = recorder.state !== 'idle' || reading;
    const next = () => Math.max(0, ...media.map((item) => item.position)) + 1;
    const room = limits.photos === null ? Infinity : limits.photos - photos.length - (before?.photos ?? 0);

    useEffect(() => onBusy(busy), [busy, onBusy]);
    useEffect(() => {
        if (!on) {
            return;
        }
        const ask = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', ask);

        return () => window.removeEventListener('beforeunload', ask);
    }, [on]);

    async function takePhotos(files: File[]) {
        setReading(true);
        const id = await ensure();
        const bad: string[] = [];
        let position = next();
        for (const file of files.slice(0, Math.max(0, room))) {
            if (!(await addPhoto(file, id, position++).catch(() => null))) {
                bad.push(file.name);
            }
        }
        setUnread(
            files.length > room
                ? [...bad, t('capture.photos_full', { limit: limits.photos ?? 0 })]
                : bad.map((name) => t('capture.unread_photo', { name })),
        );
        setReading(false);
    }

    async function takeSound(files: File[]) {
        setReading(true);
        const id = await ensure();
        let position = next();
        let trouble: Trouble | null = null;
        for (const file of files) {
            trouble = (await importSound(file, id, position, limits.voice_seconds)) ?? trouble;
            position += 100;
        }
        recorder.setTrouble(trouble);
        setReading(false);
    }

    const move = (at: number, by: -1 | 1) => {
        const [one, other] = [photos[at], photos[at + by]];
        void patchMedia(one.id, { position: other.position }).then(() => patchMedia(other.id, { position: one.position }));
    };

    const note = draft && !draft.more && (
        <div>
            <label htmlFor="note" className="mb-1 block font-display text-xl font-semibold">
                {t('capture.note')} <span className="text-base font-normal text-soft">({t('common.optional')})</span>
            </label>
            <textarea
                id="note"
                className="field"
                rows={4}
                maxLength={5000}
                placeholder={t('capture.note_hint')}
                value={draft.note}
                onChange={(event) => change({ note: event.target.value })}
            />
            {!voice && <p className="mt-1 text-soft">{t('capture.note_speak')}</p>}
        </div>
    );

    return (
        <div className="grid gap-8">
            {!stores && <Notice tone="stop">{t('capture.no_storage')}</Notice>}
            {!voice && note}
            {(voice || voices.length > 0) && (
                <section aria-label={t('capture.voice')}>
                    <div className="sheet grid justify-items-center gap-4 px-4 py-8 text-center">
                        {on ? (
                            <>
                                <p className="font-display text-5xl font-semibold" role="timer" aria-label={t('capture.length')}>
                                    {clock(recorder.ms)}
                                </p>
                                <span aria-hidden className="flex h-10 items-center gap-1">
                                    {[0.35, 0.6, 0.85, 1, 0.85, 0.6, 0.35].map((share, n) => (
                                        <span
                                            key={n}
                                            className="w-1.5 rounded-full bg-gecko transition-[height] duration-100"
                                            style={{ height: `${6 + recorder.level * share * 34}px` }}
                                        />
                                    ))}
                                </span>
                                <p className="text-soft" role="status">
                                    {t(recorder.state === 'paused' ? 'capture.paused' : 'capture.recording')}
                                </p>
                                <div className="flex w-full max-w-sm gap-3">
                                    <Button
                                        look="plain"
                                        className="min-h-14 flex-1"
                                        onClick={() => recorder.pause(recorder.state !== 'paused')}
                                    >
                                        {recorder.state === 'paused' ? (
                                            <Play className="size-5" aria-hidden />
                                        ) : (
                                            <Pause className="size-5" aria-hidden />
                                        )}
                                        {t(recorder.state === 'paused' ? 'capture.go_on' : 'capture.pause')}
                                    </Button>
                                    <Button className="min-h-14 flex-1" onClick={() => void recorder.stop()}>
                                        <Square className="size-5" aria-hidden />
                                        {t('capture.stop')}
                                    </Button>
                                </div>
                            </>
                        ) : (
                            <>
                                <button
                                    type="button"
                                    disabled={!draft || busy || !stores}
                                    onClick={() => void ensure().then((id) => recorder.start(id, next()))}
                                    aria-label={t(voices.length > 0 ? 'capture.record_more' : 'capture.record')}
                                    className="grid size-28 place-items-center rounded-full bg-teal text-on-teal transition-colors hover:brightness-110 disabled:opacity-55"
                                >
                                    <Mic className="size-11" aria-hidden />
                                </button>
                                <p className="max-w-sm">
                                    <strong className="block font-display text-lg">
                                        {t(
                                            recorder.state === 'saving'
                                                ? 'capture.saving'
                                                : recorder.state === 'starting'
                                                  ? 'capture.starting'
                                                  : voices.length > 0
                                                    ? 'capture.record_more'
                                                    : 'capture.record',
                                        )}
                                    </strong>
                                    <span className="text-soft">{t('capture.say')}</span>
                                </p>
                            </>
                        )}
                    </div>
                    {recorder.trouble && (
                        <Notice tone="stop" className="mt-3">
                            {t(`trouble.${recorder.trouble}`)}
                        </Notice>
                    )}
                    {voices.length > 0 && (
                        <ul className="mt-3 divide-y divide-line">
                            {voices.map((item, n) => (
                                <Voice key={item.id} media={item} n={n + 1} />
                            ))}
                        </ul>
                    )}
                    <div className="mt-3 flex">
                        <Pick
                            icon={FileAudio}
                            label={t('capture.import')}
                            accept="audio/*,.opus,.ogg,.m4a,.amr"
                            disabled={!draft || busy || !stores}
                            onFiles={(files) => void takeSound(files)}
                        />
                    </div>
                </section>
            )}

            <section aria-label={t('capture.photos')}>
                <h2 className="mb-3 text-xl">{t('capture.photos')}</h2>
                {photos.length > 0 && (
                    <ul className="mb-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        {photos.map((item, n) => (
                            <Shot key={item.id} media={item} n={n + 1} count={photos.length} move={(by) => move(n, by)} />
                        ))}
                    </ul>
                )}
                <div className="flex flex-wrap gap-3">
                    <Pick
                        icon={Camera}
                        label={t('capture.camera')}
                        accept="image/*"
                        camera
                        disabled={!draft || reading || !stores}
                        onFiles={(files) => void takePhotos(files)}
                    />
                    <Pick
                        icon={Image}
                        label={t('capture.gallery')}
                        accept="image/jpeg,image/png,image/webp"
                        disabled={!draft || reading || !stores}
                        onFiles={(files) => void takePhotos(files)}
                    />
                </div>
                {reading && (
                    <p role="status" className="mt-2 text-soft">
                        {t('capture.reading')}
                    </p>
                )}
                {unread.map((text) => (
                    <p key={text} role="alert" className="mt-2 font-medium text-stop">
                        {text}
                    </p>
                ))}
            </section>

            {children}

            {voice && note}
        </div>
    );
}
