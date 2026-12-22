import { Head, Link, router, usePage, usePoll } from '@inertiajs/react';
import { Check, FileText, Pencil, Sparkles } from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';
import { CapturePad } from '@/components/capture';
import { Consent } from '@/components/consent';
import { Form } from '@/components/form';
import { numberOf, Status } from '@/components/log';
import { Photos, Voices } from '@/components/media';
import { useDrafts } from '@/components/outbox';
import { Rows, type Save, Sure } from '@/components/rows';
import { Button, ButtonLink, Dialog, Facts, Notice, Section, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api, ApiError } from '@/lib/api';
import { useCapture } from '@/lib/capture';
import { type Key, useText } from '@/lib/i18n';
import { ownerOf } from '@/lib/owner';
import { to } from '@/lib/path';
import { usePlayer } from '@/lib/player';
import { takeProblem } from '@/lib/problem';
import { onArrival } from '@/lib/sender';
import { query, useLoad } from '@/lib/works';
import type { Lists, Log, Shared } from '@/types';

interface Props {
    log: Log;
    lists: Lists;
}

export default function Show({ log: first, lists }: Props) {
    const { t, project, date, label, locale, time } = useText();
    const { props } = usePage<Shared>();
    const company = props.company!;
    const [log, setLog] = useState(first);
    const [note, setNote] = useState<ReturnType<typeof takeProblem>>(null);
    const [dialog, setDialog] = useState<'day' | 'consent' | 'approve' | 'return' | 'reopen' | 'delete' | 'again' | null>(null);
    const [adding, setAdding] = useState(false);
    const player = usePlayer();
    const { act, busy, error } = useAct();
    const owner = ownerOf(props)!;
    const waitingHere = useDrafts(owner).filter((draft) => draft.log_id === log.id && draft.state === 'ready').length > 0;

    useEffect(() => setLog(first), [first]);
    useEffect(() => setNote(takeProblem(first.id)), [first.id]);
    useEffect(
        () =>
            onArrival((_, { id }) => {
                if (id === first.id) {
                    void refresh('log', 'company');
                }
            }),
        [first.id],
    );

    const open = !['read_only', 'suspended'].includes(company.access.state);
    const writes = open && company.rights['logs.write'];
    const approves = open && company.rights['logs.approve'];
    const editable = writes && log.status === 'review';
    const unchecked =
        Object.values(log.items)
            .flat()
            .filter((item) => item.needs_check).length + log.photos.filter((photo) => photo.needs_check).length;
    const { ai } = company.access;
    /** Is there something here that the AI can read? */
    const readable =
        ai === 'full' ? log.voice_notes.length + log.photos.length > 0 || !!log.capture_notes : ai === 'text' && !!log.capture_notes;
    const base = `logs/${log.id}`;

    const save: Save = async (work) => {
        try {
            setLog(await work);
        } catch (problem) {
            if (problem instanceof ApiError && problem.code === 'CONFLICT') {
                await refresh('log');
            }
            throw problem;
        }
    };
    const change = (name: string, work: () => Promise<Log>) => act(name, () => save(work()));
    const move = (name: 'submit' | 'approve' | 'reopen') =>
        change(name, () => api<Log>('POST', `${base}/${name}`, { body: { lock_version: log.lock_version } })).then(() => {
            setDialog(null);
            window.scrollTo({ top: 0 });
        });
    const process = () => {
        setDialog(null);
        setNote(null);
        void change('process', () => api<Log>('POST', `${base}/process`));
    };
    const askAi = () => (props.me!.consented ? process() : setDialog('consent'));

    return (
        <>
            <Head title={`${numberOf(log)}, ${date(log.date)}`} />
            <Title
                note={
                    <>
                        {project(log.project)}, {date(log.date)}
                        {log.shift !== 'full_day' && `, ${label('shifts', log.shift)}`}
                    </>
                }
                actions={<Status status={log.status} />}
            >
                {t('log.title', { number: numberOf(log) })}
            </Title>

            {note && (
                <Notice tone="gap" className="mb-5">
                    {note[locale]}
                </Notice>
            )}
            {error && (
                <Notice tone="stop" className="mb-5">
                    {error.text(locale)}
                </Notice>
            )}
            {log.problem && log.status === 'review' && (
                <Notice tone="gap" className="mb-5">
                    {t(`problem.${log.problem}` as Key)}
                </Notice>
            )}
            {log.return_note && log.status === 'review' && (
                <Notice tone="gap" className="mb-5">
                    <strong>{t('log.returned')}</strong> <span className="whitespace-pre-line wrap-anywhere">{log.return_note}</span>
                </Notice>
            )}

            {log.status === 'processing' ? (
                <Working log={log} />
            ) : log.status === 'draft' ? (
                <Draft log={log} />
            ) : (
                <>
                    <Day log={log} onEdit={editable ? () => setDialog('day') : undefined} />
                    {log.open_questions.length > 0 && editable && (
                        <Section title={t('log.questions')} note={t('log.questions_note')}>
                            <ul className="sheet divide-y divide-line">
                                {log.open_questions.map((question) => (
                                    <li key={question} className="flex flex-wrap items-center justify-between gap-x-4 px-4 py-2">
                                        <span className="min-w-0 flex-1 basis-60 wrap-anywhere">{question}</span>
                                        <Button
                                            look="quiet"
                                            disabled={busy !== null}
                                            onClick={() =>
                                                void change('question', () =>
                                                    api<Log>('PATCH', base, {
                                                        body: {
                                                            open_questions: log.open_questions.filter((one) => one !== question),
                                                            lock_version: log.lock_version,
                                                        },
                                                    }),
                                                )
                                            }
                                        >
                                            {t('log.question_done')}
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}
                    {log.log_type === 'normal' && (
                        <Rows
                            log={log}
                            lists={lists}
                            player={player}
                            editable={editable}
                            busy={busy !== null}
                            change={change}
                            save={save}
                        />
                    )}
                </>
            )}
            {log.status !== 'processing' && (
                <>
                    <Photos log={log} lists={lists} editable={writes && ['draft', 'review'].includes(log.status)} save={save} />
                    <Voices log={log} player={player} editable={writes && ['draft', 'review'].includes(log.status)} save={save} />
                    {log.capture_notes && (
                        <Section title={t('capture.note')}>
                            <p className="sheet px-4 py-3 whitespace-pre-line wrap-anywhere">{log.capture_notes}</p>
                        </Section>
                    )}
                </>
            )}

            {writes && ['draft', 'review'].includes(log.status) && log.log_type === 'normal' && (
                <Section title={t('log.more')}>
                    {adding ? (
                        <More log={log} lists={lists} owner={owner} onDone={() => setAdding(false)} />
                    ) : (
                        <div className="flex flex-wrap gap-2">
                            <Button look="plain" onClick={() => setAdding(true)}>
                                {t(ai === 'full' ? 'log.add_media' : 'log.add_photos')}
                            </Button>
                            {log.status === 'review' && readable && (
                                <Button
                                    look="plain"
                                    disabled={busy !== null || waitingHere}
                                    onClick={() => (Object.values(log.items).flat().length > 0 ? setDialog('again') : askAi())}
                                >
                                    <Sparkles className="size-5" aria-hidden />
                                    {t(log.process_count > 0 ? 'log.ai_again' : 'log.ai')}
                                </Button>
                            )}
                        </div>
                    )}
                </Section>
            )}
            {log.status === 'draft' && writes && (
                <div className="mb-8 grid gap-3">
                    <div className="flex flex-wrap gap-2">
                        {ai !== 'none' && (
                            <Button disabled={busy !== null || !readable || waitingHere} onClick={askAi}>
                                <Sparkles className="size-5" aria-hidden />
                                {t('log.ai')}
                            </Button>
                        )}
                        <Button
                            look={ai === 'none' ? undefined : 'plain'}
                            disabled={busy !== null}
                            onClick={() => void change('write', () => api<Log>('POST', `${base}/write`))}
                        >
                            <Pencil className="size-5" aria-hidden />
                            {t('capture.by_hand')}
                        </Button>
                    </div>
                </div>
            )}
            {writes && log.revision === 1 && ['draft', 'review'].includes(log.status) && (
                <div className="mb-8 flex">
                    <Button look="danger" onClick={() => setDialog('delete')}>
                        {t('log.delete')}
                    </Button>
                </div>
            )}

            {['review', 'pending_approval', 'approved'].includes(log.status) && (
                <Bottom>
                    {log.status === 'approved' ? (
                        <>
                            <p className="min-w-0 flex-1 basis-52 text-soft">
                                {log.approved_by && t('log.approved_by', { name: log.approved_by.name, time: time(log.approved_at!) })}
                            </p>
                            {approves && (
                                <Button look="plain" onClick={() => setDialog('reopen')}>
                                    {t('log.reopen')}
                                </Button>
                            )}
                            <ButtonLink href={to(`/logs/${log.id}/report`)}>
                                <FileText className="size-5" aria-hidden />
                                {t('log.report')}
                            </ButtonLink>
                        </>
                    ) : (
                        <>
                            <p className={`min-w-0 flex-1 basis-52 ${unchecked > 0 ? 'font-medium text-gap' : 'text-soft'}`}>
                                {log.status === 'pending_approval' && !approves
                                    ? t('log.waiting', { name: log.submitted_by?.name ?? '' })
                                    : unchecked > 0
                                      ? t('log.unchecked', { n: unchecked })
                                      : t('log.checked')}
                            </p>
                            <ButtonLink look="plain" href={to(`/logs/${log.id}/report`)}>
                                {t('log.draft_pdf')}
                            </ButtonLink>
                            {log.status === 'pending_approval' && approves && (
                                <Button look="plain" onClick={() => setDialog('return')}>
                                    {t('log.return')}
                                </Button>
                            )}
                            {approves ? (
                                <Button disabled={busy !== null || waitingHere} onClick={() => setDialog('approve')}>
                                    <Check className="size-5" aria-hidden />
                                    {t('log.approve')}
                                </Button>
                            ) : (
                                writes &&
                                log.status === 'review' && (
                                    <Button disabled={busy !== null || waitingHere} onClick={() => void move('submit')}>
                                        {t('log.submit')}
                                    </Button>
                                )
                            )}
                        </>
                    )}
                </Bottom>
            )}

            <Consent open={dialog === 'consent'} onClose={() => setDialog(null)} onAgree={process} />
            <Dialog title={t('log.approve_title')} open={dialog === 'approve'} onClose={() => setDialog(null)}>
                <Ask
                    text={t(unchecked > 0 ? 'log.approve_unchecked' : 'log.approve_text', { n: unchecked })}
                    yes={t('log.approve')}
                    busy={busy !== null}
                    onYes={() => void move('approve')}
                    onNo={() => setDialog(null)}
                />
            </Dialog>
            <Dialog title={t('log.reopen_title')} open={dialog === 'reopen'} onClose={() => setDialog(null)}>
                <Ask
                    text={t('log.reopen_text', { n: log.revision + 1 })}
                    yes={t('log.reopen')}
                    busy={busy !== null}
                    onYes={() => void move('reopen')}
                    onNo={() => setDialog(null)}
                />
            </Dialog>
            <Dialog title={t('log.ai_again')} open={dialog === 'again'} onClose={() => setDialog(null)}>
                <Ask
                    text={t('log.ai_again_text')}
                    yes={t('log.ai_again')}
                    busy={busy !== null}
                    onYes={askAi}
                    onNo={() => setDialog(null)}
                />
            </Dialog>
            <Dialog title={t('log.return')} open={dialog === 'return'} onClose={() => setDialog(null)}>
                <Form
                    fields={[{ name: 'note', label: t('log.return_note'), type: 'textarea', max: 500 }]}
                    submit={t('log.return')}
                    onSend={async (values) => {
                        await save(api<Log>('POST', `${base}/return`, { body: { ...values, lock_version: log.lock_version } }));
                        setDialog(null);
                    }}
                />
            </Dialog>
            <Dialog title={t('log.delete')} open={dialog === 'delete'} onClose={() => setDialog(null)}>
                <p className="mb-4">{t('log.delete_text')}</p>
                <Sure
                    label={t('log.delete')}
                    question={t('log.delete_sure', { number: numberOf(log) })}
                    onYes={async () => {
                        await api('DELETE', base);
                        router.visit(to('/today'), { replace: true });
                    }}
                />
            </Dialog>
            <Dialog title={t('day.title')} open={dialog === 'day'} onClose={() => setDialog(null)}>
                <DayForm
                    log={log}
                    lists={lists}
                    onSend={async (values) => {
                        await save(api<Log>('PATCH', base, { body: { ...values, lock_version: log.lock_version } }));
                        setDialog(null);
                    }}
                />
            </Dialog>
        </>
    );
}

/** The one next step, always in reach of the thumb. */
export function Bottom({ children }: { children: ReactNode }) {
    return (
        <div className="no-print sticky bottom-[calc(3.75rem+env(safe-area-inset-bottom))] z-10 -mx-4 mt-8 flex flex-wrap items-center justify-end gap-2 border-t border-line bg-sheet px-4 py-3 sm:-mx-6 sm:px-6 lg:bottom-0 lg:mx-0 lg:rounded-t-xl lg:border-x">
            {children}
        </div>
    );
}

function Ask({ text, yes, busy, onYes, onNo }: { text: string; yes: string; busy: boolean; onYes: () => void; onNo: () => void }) {
    const { t } = useText();

    return (
        <>
            <p>{text}</p>
            <div className="mt-5 flex flex-wrap gap-2">
                <Button disabled={busy} onClick={onYes}>
                    {yes}
                </Button>
                <Button look="plain" onClick={onNo}>
                    {t('common.cancel')}
                </Button>
            </div>
        </>
    );
}

export function Day({ log, onEdit }: { log: Log; onEdit?: () => void }) {
    const { t, label, amount, locale } = useText();
    const summary = locale === 'en' ? (log.summary_en ?? log.summary_bn) : (log.summary_bn ?? log.summary_en);

    return (
        <Section
            title={t('log.summary')}
            actions={
                onEdit && (
                    <Button look="quiet" onClick={onEdit}>
                        <Pencil className="size-5" aria-hidden />
                        {t('common.edit')}
                    </Button>
                )
            }
        >
            <div className="grid gap-3">
                {log.log_type === 'no_work' && (
                    <Notice>
                        <strong>{t('log.no_work')}</strong> {label('no_work_reasons', log.no_work_reason)}
                    </Notice>
                )}
                {summary ? (
                    <p className="sheet px-4 py-3 text-lg whitespace-pre-line wrap-anywhere">{summary}</p>
                ) : (
                    log.log_type === 'normal' && <p className="text-soft">{t('log.no_summary')}</p>
                )}
                <Facts
                    rows={[
                        [t('day.weather'), [label('weathers', log.weather), log.weather_note].filter(Boolean).join(', ')],
                        [t('day.hours_lost'), log.hours_lost === null ? null : t('day.hours', { n: amount(log.hours_lost) })],
                        [t('field.author'), log.author?.name],
                    ]}
                />
                <Forecast log={log} />
            </div>
        </Section>
    );
}

/** What the forecast model says of that day. A person decides, because nobody measured it on the site. */
function Forecast({ log }: { log: Log }) {
    const { t, label, amount } = useText();
    const { parts } = usePage<Shared>().props.company!.access;
    const { data } = useLoad(
        () =>
            parts.weather && log.project.id !== 'sample'
                ? api<{
                      days: {
                          condition: string | null;
                          rain: number | null;
                          wet_hours: number | null;
                          high: number | null;
                          low: number | null;
                      }[];
                  }>('GET', `weather${query({ project_id: log.project.id, from: log.date, to: log.date })}`)
                : Promise.resolve({ days: [] }),
        [log.project.id, log.date, parts.weather],
    );
    const day = data?.days[0];
    if (!day || day.condition === null) {
        return null;
    }

    return (
        <p className="text-sm text-soft">
            {t('weather.seen', {
                what: label('weathers', day.condition),
                rain: amount(day.rain ?? 0),
                high: day.high === null ? '—' : amount(Math.round(day.high)),
            })}{' '}
            {t('weather.source')}
        </p>
    );
}

function DayForm({ log, lists, onSend }: { log: Log; lists: Lists; onSend: (values: Record<string, unknown>) => Promise<void> }) {
    const { t, label } = useText();
    const other = log.language === 'bn' ? 'en' : 'bn';
    const choices = (group: string, values: string[]) => values.map((value) => ({ value, label: label(group, value) }));

    return (
        <Form
            columns
            values={{ ...log }}
            fields={[
                { name: `summary_${log.language}`, label: t('log.summary'), type: 'textarea', rows: 4, max: 3000, optional: true },
                ...(log[`summary_${other}`]
                    ? [
                          {
                              name: `summary_${other}`,
                              label: t(other === 'en' ? 'day.summary_en' : 'day.summary_bn'),
                              type: 'textarea' as const,
                              rows: 4,
                              max: 3000,
                              optional: true,
                          },
                      ]
                    : []),
                { name: 'weather', label: t('day.weather'), type: 'select', optional: true, options: choices('weathers', lists.weather) },
                { name: 'weather_note', label: t('day.weather_note'), optional: true, max: 300 },
                { name: 'hours_lost', label: t('day.hours_lost_n'), type: 'number', optional: true },
                {
                    name: 'log_type',
                    label: t('day.type'),
                    type: 'select',
                    options: [
                        { value: 'normal', label: t('day.worked') },
                        { value: 'no_work', label: t('log.no_work') },
                    ],
                },
                {
                    name: 'no_work_reason',
                    label: t('no_work.reason'),
                    type: 'select',
                    options: choices('no_work_reasons', lists.no_work_reasons),
                    when: (values) => values.log_type === 'no_work',
                },
                // Printed reports carry the date and shift in their number, so they stay once there is one.
                ...(log.revision === 1
                    ? [
                          { name: 'date', label: t('field.date'), type: 'date' as const },
                          { name: 'shift', label: t('field.shift'), type: 'select' as const, options: choices('shifts', lists.shifts) },
                      ]
                    : []),
            ]}
            onSend={onSend}
        />
    );
}

/** What the server is doing with the log at this moment. */
function Working({ log }: { log: Log }) {
    const { t, num } = useText();
    usePoll(4000, { only: ['log'] });

    return (
        <section className="sheet mb-8 px-5 py-6" aria-live="polite">
            <h2 className="text-xl">{t('working.title')}</h2>
            <p className="mt-1 text-soft">{t('working.note')}</p>
            <ol className="mt-4 grid gap-3">
                {log.progress?.steps.map((step) => (
                    <li key={step.step} className="flex items-center gap-3">
                        <span
                            aria-hidden
                            className={`grid size-7 shrink-0 place-items-center rounded-full border-2 ${step.state === 'done' ? 'border-good bg-good-wash text-good' : step.state === 'failed' ? 'border-stop text-stop' : step.state === 'next' ? 'border-line' : 'animate-pulse border-teal'}`}
                        >
                            {step.state === 'done' && <Check className="size-4" />}
                        </span>
                        <span className={step.state === 'next' ? 'text-soft' : 'font-medium'}>
                            {t(`working.${step.step}`)}
                            {step.total > 1 && ` (${num(step.done)}/${num(step.total)})`}
                            <span className="ml-2 font-normal text-soft">{t(`working.state_${step.state}`)}</span>
                        </span>
                    </li>
                ))}
            </ol>
            {log.progress?.waiting_for && (
                <Notice tone="gap" className="mt-4">
                    {t(`working.wait_${log.progress.waiting_for}`)}
                </Notice>
            )}
            <p className="mt-4">
                <Link className="link" href={to('/today')}>
                    {t('sent.today')}
                </Link>
            </p>
        </section>
    );
}

function Draft({ log }: { log: Log }) {
    const { t } = useText();
    const count = log.voice_notes.length + log.photos.length;

    return <Notice className="mb-6">{t(count > 0 || log.capture_notes ? 'log.draft_ready' : 'log.draft_empty')}</Notice>;
}

/** More recordings and photos for a log the server already has. */
function More({ log, lists, owner, onDone }: { log: Log; lists: Lists; owner: string; onDone: () => void }) {
    const { t, project } = useText();
    const { access } = usePage<Shared>().props.company!;
    const [busy, setBusy] = useState(false);
    const capture = useCapture(
        {
            owner,
            log_id: log.id,
            more: true,
            project_id: log.project.id,
            project_name: project(log.project),
            date: log.date,
            shift: log.shift,
            language: log.language,
            note: '',
            carry: false,
            finish: 'keep',
        },
        null,
    );

    return (
        <div className="grid gap-5">
            <CapturePad
                capture={capture}
                limits={{ voice_seconds: lists.upload.voice_seconds, photos: access.photos_per_log }}
                before={{ photos: log.photos.length }}
                voice={access.ai === 'full'}
                onBusy={setBusy}
            />
            <div className="flex flex-wrap gap-2">
                <Button disabled={busy || capture.media.length === 0} onClick={() => void capture.finish({}).then(onDone)}>
                    {t('log.send_media')}
                </Button>
                <Button look="plain" disabled={busy} onClick={onDone}>
                    {t('common.close')}
                </Button>
            </div>
        </div>
    );
}
