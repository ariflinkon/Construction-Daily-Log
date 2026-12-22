import { ArrowDown, ArrowUp, Check, Pencil, Play, Plus, Square } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { Form } from '@/components/form';
import { Button, Dialog, Tag } from '@/components/ui';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import type { Player } from '@/lib/player';
import { readRow, rowFields, rowText, sectionName, showRow } from '@/lib/rows';
import type { Item, Lists, Log } from '@/types';

interface Props {
    log: Log;
    lists: Lists;
    player: Player;
    editable: boolean;
    busy: boolean;
    /** Runs a change that answers with the whole log. */
    change: (name: string, work: () => Promise<Log>) => Promise<unknown>;
    /** For the dialogs, which show their own errors. */
    save: Save;
}

/** Waits for a change and shows the log it answers with. Throws what the server refused. */
export type Save = (work: Promise<Log>) => Promise<void>;

/** Everything the day was made of, one list per subject, in the order of the printed report. */
export function Rows({ log, lists, player, editable, busy, change, save }: Props) {
    const text = useText();
    const { t } = text;
    const [open, setOpen] = useState<{ section: string; item: Item | null } | null>(null);
    // From the log as it is now, so that saving after a conflict uses the newest version.
    const current = (open?.item && log.items[open.section].find((item) => item.id === open.item!.id)) ?? null;
    const names = Object.keys(lists.sections);
    const filled = names.filter((name) => log.items[name].length > 0);
    const empty = names.filter((name) => log.items[name].length === 0);
    const ways = new Map(log.voice_notes.map((note) => [note.id, note.has_audio]));

    const hear = (item: Item) =>
        item.source.type === 'voice' &&
        item.source.id &&
        item.source.start_ms !== null &&
        ways.get(item.source.id) && (
            <button
                type="button"
                className="inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-teal hover:bg-sunk"
                aria-label={t(player.playing === item.id ? 'log.stop_sound' : 'log.hear', {
                    what: rowText(item.section, item.data, lists.sections[item.section], text).title,
                })}
                onClick={() =>
                    player.playing === item.id
                        ? player.stop()
                        : void player.play(item.id, item.source.id!, item.source.start_ms!, item.source.end_ms)
                }
            >
                {player.playing === item.id ? <Square className="size-5" aria-hidden /> : <Play className="size-5" aria-hidden />}
            </button>
        );

    return (
        <>
            {filled.map((section) => (
                <section key={section} className="mb-6" aria-labelledby={`section-${section}`}>
                    <div className="mb-2 flex items-center justify-between gap-2">
                        <h2 id={`section-${section}`} className="text-lg">
                            {t(sectionName(section))}
                        </h2>
                        {editable && (
                            <Button look="quiet" onClick={() => setOpen({ section, item: null })}>
                                <Plus className="size-5" aria-hidden />
                                {t('log.add_row')}
                                <span className="sr-only">: {t(sectionName(section))}</span>
                            </Button>
                        )}
                    </div>
                    <ul className="sheet divide-y divide-line">
                        {log.items[section].map((item) => {
                            const { title, rest } = rowText(section, item.data, lists.sections[section], text);

                            return (
                                <li
                                    key={item.id}
                                    id={`row-${item.id}`}
                                    className={`flex scroll-mt-20 items-start gap-1 px-2 py-1.5 ${item.needs_check ? 'bg-gap-wash' : ''}`}
                                >
                                    <div className="min-w-0 flex-1 px-2 py-2">
                                        <p className="font-medium whitespace-pre-line wrap-anywhere">
                                            {title}
                                            {item.data.resolved && (
                                                <span className="ml-2">
                                                    <Tag tone="good">{t('log.resolved')}</Tag>
                                                </span>
                                            )}
                                        </p>
                                        {rest.length > 0 && <p className="text-soft wrap-anywhere">{rest.join(' · ')}</p>}
                                        {item.needs_check && (
                                            <div className="mt-1 flex flex-wrap items-center gap-x-3">
                                                <span className="font-medium text-gap">{t('log.check')}</span>
                                                {editable && (
                                                    <button
                                                        type="button"
                                                        disabled={busy}
                                                        className="link inline-flex min-h-11 items-center gap-1"
                                                        onClick={() =>
                                                            void change('row', () =>
                                                                api('PATCH', `items/${item.id}`, {
                                                                    body: { needs_check: false, lock_version: item.lock_version },
                                                                }),
                                                            )
                                                        }
                                                    >
                                                        <Check className="size-4" aria-hidden />
                                                        {t('log.is_right')}
                                                        <span className="sr-only">: {title}</span>
                                                    </button>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                    {hear(item)}
                                    {editable && (
                                        <button
                                            type="button"
                                            className="inline-flex size-11 shrink-0 items-center justify-center rounded-lg text-teal hover:bg-sunk"
                                            aria-label={t('log.edit_row', { what: title })}
                                            onClick={() => setOpen({ section, item })}
                                        >
                                            <Pencil className="size-5" aria-hidden />
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                </section>
            ))}
            {empty.length > 0 && (
                <section className="mb-6">
                    <h2 className="mb-2 text-lg">{t('log.not_mentioned_title')}</h2>
                    {editable ? (
                        <div className="flex flex-wrap gap-2">
                            {empty.map((section) => (
                                <Button key={section} look="plain" onClick={() => setOpen({ section, item: null })}>
                                    <Plus className="size-5" aria-hidden />
                                    {t(sectionName(section))}
                                </Button>
                            ))}
                        </div>
                    ) : (
                        <p className="text-soft">{empty.map((section) => t(sectionName(section))).join(', ')}</p>
                    )}
                </section>
            )}
            <Dialog title={open ? t(sectionName(open.section)) : ''} open={open !== null} onClose={() => setOpen(null)}>
                {open && (
                    <RowForm
                        key={current?.id ?? open.section}
                        log={log}
                        lists={lists}
                        section={open.section}
                        item={current}
                        hear={current ? hear(current) : null}
                        save={save}
                        onDone={() => setOpen(null)}
                    />
                )}
            </Dialog>
        </>
    );
}

function RowForm({
    log,
    lists,
    section,
    item,
    hear,
    save,
    onDone,
}: {
    log: Log;
    lists: Lists;
    section: string;
    item: Item | null;
    hear: ReactNode;
    save: Save;
    onDone: () => void;
}) {
    const text = useText();
    const { t } = text;
    const [moving, setMoving] = useState(false);
    const ids = log.items[section].map((row) => row.id);
    const at = item ? ids.indexOf(item.id) : -1;
    const [key] = useState(() => crypto.randomUUID());

    async function move(by: -1 | 1) {
        const next = [...ids];
        [next[at], next[at + by]] = [next[at + by], next[at]];
        setMoving(true);
        await save(api<Log>('PUT', `logs/${log.id}/items/order`, { body: { section, ids: next } }))
            .catch(() => undefined)
            .finally(() => setMoving(false));
    }

    return (
        <div className="grid gap-4">
            {item?.spoken && (
                <div className="flex items-start gap-2 rounded-xl bg-sunk px-4 py-2">
                    <p className="min-w-0 flex-1 py-2">
                        <span className="block text-sm text-soft">
                            {t(item.source.type === 'note' ? 'log.from_note' : 'log.from_voice')}
                        </span>
                        <q className="wrap-anywhere">{item.spoken}</q>
                    </p>
                    {hear}
                </div>
            )}
            {item?.source.type === 'photo' && <p className="rounded-xl bg-sunk px-4 py-3">{t('log.from_photo')}</p>}
            <Form
                columns
                fields={rowFields(section, lists.sections[section], lists, text)}
                values={item ? showRow(item.data, text) : {}}
                submit={t(item ? 'common.save' : 'log.add_row')}
                onSend={async (values) => {
                    const data = readRow(values, lists, text);
                    await save(
                        item
                            ? api<Log>('PATCH', `items/${item.id}`, { body: { data, needs_check: false, lock_version: item.lock_version } })
                            : api<Log>('POST', `logs/${log.id}/items`, { key, body: { section, data } }),
                    );
                    onDone();
                }}
            />
            {item && (
                <div className="flex flex-wrap items-center gap-2 border-t border-line pt-3">
                    <Button look="quiet" disabled={at <= 0 || moving} onClick={() => void move(-1)}>
                        <ArrowUp className="size-5" aria-hidden />
                        {t('log.up')}
                    </Button>
                    <Button look="quiet" disabled={at === ids.length - 1 || moving} onClick={() => void move(1)}>
                        <ArrowDown className="size-5" aria-hidden />
                        {t('log.down')}
                    </Button>
                    <Sure
                        label={t('log.delete_row')}
                        question={t('log.delete_row_sure')}
                        onYes={async () => {
                            await save(api<Log>('DELETE', `items/${item.id}`));
                            onDone();
                        }}
                    />
                </div>
            )}
        </div>
    );
}

/** Asks once more, in place, before something is deleted. */
export function Sure({ label, question, onYes }: { label: string; question: string; onYes: () => Promise<unknown> }) {
    const { t, locale } = useText();
    const [asking, setAsking] = useState(false);
    const [state, setState] = useState<'open' | 'busy' | string>('open');
    if (!asking) {
        return (
            <Button look="danger" className="ml-auto" onClick={() => setAsking(true)}>
                {label}
            </Button>
        );
    }

    return (
        <div className="grid w-full gap-2" role="group" aria-label={question}>
            <p className="font-medium">{question}</p>
            {state !== 'open' && state !== 'busy' && (
                <p role="alert" className="text-stop">
                    {state}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button
                    look="danger"
                    disabled={state === 'busy'}
                    onClick={() => {
                        setState('busy');
                        onYes().catch((error) => setState(error.text?.(locale) ?? t('common.failed')));
                    }}
                >
                    {t('common.yes_delete')}
                </Button>
                <Button look="plain" onClick={() => setAsking(false)}>
                    {t('common.cancel')}
                </Button>
            </div>
        </div>
    );
}
