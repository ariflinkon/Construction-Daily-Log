import { usePage } from '@inertiajs/react';
import { ArrowDown, ArrowUp, PencilRuler, Play, Square } from 'lucide-react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { Markup } from '@/components/marks';
import { type Save, Sure } from '@/components/rows';
import { Button, Dialog, Notice, Section, Tag } from '@/components/ui';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Player } from '@/lib/player';
import type { Lists, Log, Photo, Shared, VoiceNote } from '@/types';

export const photoFile = (photo: Pick<Photo, 'id'>, thumb = false): string =>
    to(`/api/v1/photos/${photo.id}/file${thumb ? '?size=thumb' : ''}`);

const markedFile = (photo: Pick<Photo, 'id'>, at: number): string => to(`/api/v1/photos/${photo.id}/marked?v=${at}`);

export function Photos({ log, lists, editable, save }: { log: Log; lists: Lists; editable: boolean; save: Save }) {
    const { t, locale, label, time } = useText();
    const [open, setOpen] = useState<string | null>(null);
    const [problem, setProblem] = useState(false);
    const [drawing, setDrawing] = useState(false);
    // The browser may keep the marked copy, so a new one gets a new address.
    const [drawn, setDrawn] = useState(0);
    const { company } = usePage<Shared>().props;
    const mayDraw =
        log.id !== 'sample' &&
        company!.access.parts.marks &&
        company!.rights['logs.write'] &&
        !['read_only', 'suspended'].includes(company!.access.state);
    const at = log.photos.findIndex((photo) => photo.id === open);
    const photo = log.photos[at] as Photo | undefined;
    const main = `caption_${log.language}` as const;
    const caption = (item: Photo) => (locale === 'en' ? (item.caption_en ?? item.caption_bn) : (item.caption_bn ?? item.caption_en));
    if (log.photos.length === 0) {
        return null;
    }

    function move(by: -1 | 1) {
        const ids = log.photos.map((item) => item.id);
        [ids[at], ids[at + by]] = [ids[at + by], ids[at]];
        setProblem(false);
        save(api<Log>('PUT', `logs/${log.id}/media/order`, { body: { kind: 'photos', ids } })).catch(() => setProblem(true));
    }

    return (
        <Section title={t('capture.photos')}>
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {log.photos.map((item, n) => (
                    <li key={item.id}>
                        <button
                            type="button"
                            onClick={() => setOpen(item.id)}
                            className={`sheet block h-full w-full overflow-hidden text-left hover:brightness-98 ${item.needs_check ? 'bg-gap-wash' : ''}`}
                        >
                            <img
                                src={photoFile(item, true)}
                                alt=""
                                loading="lazy"
                                width={item.width}
                                height={item.height}
                                className={`aspect-4/3 w-full bg-sunk object-cover ${item.include_in_report ? '' : 'opacity-45'}`}
                            />
                            <span className="block p-3">
                                <span className="line-clamp-3 wrap-anywhere">{caption(item) ?? t('photo.no_caption', { n: n + 1 })}</span>
                                {item.needs_check && <span className="block text-sm font-medium text-gap">{t('log.check')}</span>}
                                {!item.include_in_report && <Tag>{t('photo.left_out')}</Tag>}
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
            <Dialog
                title={t('capture.photo_n', { n: at + 1 })}
                open={photo !== undefined}
                onClose={() => {
                    setOpen(null);
                    setDrawing(false);
                }}
            >
                {photo && drawing && (
                    <Markup
                        photo={photo}
                        onDone={(answer) => {
                            setDrawing(false);
                            if (answer) {
                                setDrawn(Date.now());
                                void save(api<Log>('GET', `logs/${log.id}`)).catch(() => setProblem(true));
                            }
                        }}
                    />
                )}
                {photo && !drawing && (
                    <div className="grid gap-4" key={photo.id}>
                        <a href={photoFile(photo)} target="_blank" rel="noreferrer" aria-label={t('photo.full')}>
                            <img
                                src={photo.marked ? markedFile(photo, drawn) : photoFile(photo)}
                                alt={caption(photo) ?? t('capture.photo_n', { n: at + 1 })}
                                width={photo.width}
                                height={photo.height}
                                className="max-h-[50vh] w-full rounded-xl bg-sunk object-contain"
                            />
                        </a>
                        {mayDraw && (
                            <Button look="plain" className="justify-self-start" onClick={() => setDrawing(true)}>
                                <PencilRuler className="size-5" aria-hidden />
                                {t(photo.marked ? 'marks.change' : 'marks.start')}
                            </Button>
                        )}
                        {photo.taken_at && (
                            <p className="text-sm text-soft">
                                {t(photo.taken_from === 'upload' ? 'photo.uploaded' : 'photo.taken', { time: time(photo.taken_at) })}
                            </p>
                        )}
                        {editable ? (
                            <>
                                <Form
                                    fields={[
                                        { name: main, label: t('photo.caption'), type: 'textarea', optional: true, max: 500, rows: 2 },
                                        {
                                            name: 'category',
                                            label: t('photo.category'),
                                            type: 'select',
                                            optional: true,
                                            options: lists.photo_categories.map((value) => ({
                                                value,
                                                label: label('photo_categories', value),
                                            })),
                                        },
                                        {
                                            name: 'related_section',
                                            label: t('photo.section'),
                                            type: 'select',
                                            optional: true,
                                            options: Object.keys(lists.sections).map((value) => ({
                                                value,
                                                label: label('sections', value),
                                            })),
                                        },
                                        { name: 'include_in_report', label: t('photo.include'), type: 'check' },
                                    ]}
                                    values={{ ...photo }}
                                    onSend={async (values) => {
                                        await save(
                                            api<Log>('PATCH', `photos/${photo.id}`, {
                                                body: { ...values, lock_version: photo.lock_version },
                                            }),
                                        );
                                        setOpen(null);
                                    }}
                                />
                                <div className="flex flex-wrap gap-2 border-t border-line pt-3">
                                    <Button look="quiet" disabled={at === 0} onClick={() => move(-1)}>
                                        <ArrowUp className="size-5" aria-hidden />
                                        {t('log.up')}
                                    </Button>
                                    <Button look="quiet" disabled={at === log.photos.length - 1} onClick={() => move(1)}>
                                        <ArrowDown className="size-5" aria-hidden />
                                        {t('log.down')}
                                    </Button>
                                    <Sure
                                        label={t('photo.delete')}
                                        question={t('photo.delete_sure')}
                                        onYes={async () => {
                                            await save(api<Log>('DELETE', `photos/${photo.id}`));
                                            setOpen(null);
                                        }}
                                    />
                                </div>
                                {problem && <Notice tone="stop">{t('common.failed')}</Notice>}
                            </>
                        ) : (
                            caption(photo) && <p>{caption(photo)}</p>
                        )}
                    </div>
                )}
            </Dialog>
        </Section>
    );
}

/** The recordings and what was heard in them. */
export function Voices({ log, player, editable, save }: { log: Log; player: Player; editable: boolean; save: Save }) {
    const { t, clock } = useText();
    const { ai } = usePage<Shared>().props.company!.access;
    const [wanted, setOpen] = useState<string | null>(null);
    const open: VoiceNote | null = log.voice_notes.find((note) => note.id === wanted) ?? null;
    if (log.voice_notes.length === 0) {
        return null;
    }

    return (
        <Section title={t('voice.title')} note={t('voice.note')}>
            <ul className="grid gap-3">
                {log.voice_notes.map((note, n) => {
                    const whole = `voice-${note.id}`;

                    return (
                        <li key={note.id} className="sheet px-4 py-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="text-base font-semibold">
                                    {t('capture.voice_n', { n: n + 1 })}{' '}
                                    <span className="font-normal text-soft">{clock(note.duration_ms)}</span>
                                </h3>
                                <div className="flex flex-wrap gap-1">
                                    {note.has_audio && (
                                        <Button
                                            look="quiet"
                                            onClick={() =>
                                                player.playing === whole ? player.stop() : void player.play(whole, note.id, 0, null)
                                            }
                                        >
                                            {player.playing === whole ? (
                                                <Square className="size-5" aria-hidden />
                                            ) : (
                                                <Play className="size-5" aria-hidden />
                                            )}
                                            {t(player.playing === whole ? 'voice.stop' : 'voice.play')}
                                        </Button>
                                    )}
                                    {editable && (
                                        <Button look="quiet" onClick={() => setOpen(note.id)}>
                                            {t('voice.edit')}
                                        </Button>
                                    )}
                                </div>
                            </div>
                            {note.segments.length > 0 && !note.transcript_edited ? (
                                <ol className="mt-1">
                                    {note.segments.map((segment) => {
                                        const key = `${note.id}-${segment.start_ms}`;

                                        return (
                                            <li key={key} className="flex gap-2">
                                                {note.has_audio ? (
                                                    <button
                                                        type="button"
                                                        className="link min-h-11 shrink-0 px-1 tabular-nums"
                                                        aria-label={t('voice.play_from', { time: clock(segment.start_ms) })}
                                                        onClick={() =>
                                                            player.playing === key
                                                                ? player.stop()
                                                                : void player.play(key, note.id, segment.start_ms, segment.end_ms)
                                                        }
                                                    >
                                                        {clock(segment.start_ms)}
                                                    </button>
                                                ) : (
                                                    <span className="shrink-0 px-1 py-2 text-soft">{clock(segment.start_ms)}</span>
                                                )}
                                                <span className={`py-2 wrap-anywhere ${player.playing === key ? 'font-semibold' : ''}`}>
                                                    {segment.text}
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ol>
                            ) : (
                                <p className="mt-1 whitespace-pre-line wrap-anywhere">
                                    {note.transcript ?? <span className="text-soft">{t('voice.not_heard')}</span>}
                                </p>
                            )}
                            {!note.has_audio && <p className="mt-1 text-sm text-soft">{t('voice.audio_gone')}</p>}
                        </li>
                    );
                })}
            </ul>
            {player.failed && (
                <Notice tone="stop" className="mt-3">
                    {t('voice.play_failed')}
                </Notice>
            )}
            <Dialog title={t('voice.edit')} open={open !== null} onClose={() => setOpen(null)}>
                {open && (
                    <div className="grid gap-4">
                        <Form
                            fields={[
                                {
                                    name: 'transcript',
                                    label: t('voice.words'),
                                    type: 'textarea',
                                    rows: 8,
                                    max: 20_000,
                                    optional: true,
                                    hint: ai === 'full' ? t('voice.edit_hint') : undefined,
                                },
                            ]}
                            values={{ transcript: open.transcript }}
                            onSend={async (values) => {
                                await save(
                                    api<Log>('PATCH', `voice-notes/${open.id}`, { body: { ...values, lock_version: open.lock_version } }),
                                );
                                setOpen(null);
                            }}
                        />
                        <div className="flex border-t border-line pt-3">
                            <Sure
                                label={t('voice.delete')}
                                question={t('voice.delete_sure')}
                                onYes={async () => {
                                    await save(api<Log>('DELETE', `voice-notes/${open.id}`));
                                    setOpen(null);
                                }}
                            />
                        </div>
                    </div>
                )}
            </Dialog>
        </Section>
    );
}
