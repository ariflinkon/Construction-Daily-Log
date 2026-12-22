import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CapturePad } from '@/components/capture';
import { Consent } from '@/components/consent';
import { FieldRow, Form } from '@/components/form';
import { useSending } from '@/components/outbox';
import { Bar, Button, ButtonLink, Empty, Notice, Title } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useCapture } from '@/lib/capture';
import { type Draft, removeDraft } from '@/lib/device';
import { today, useText } from '@/lib/i18n';
import { ownerOf } from '@/lib/owner';
import { to } from '@/lib/path';
import { keepProblem } from '@/lib/problem';
import { onArrival, retry } from '@/lib/sender';
import type { Item, Lists, Locale, Log, Project, Shared } from '@/types';

interface Props {
    projects: Project[];
    project: string | null;
    no_work: boolean;
    language: Locale;
    lists: Lists;
}

interface Before {
    date: string;
    manpower: Item[];
    equipment: Item[];
    issues: Item[];
    next_day: Item[];
}

/** The page may come from the phone's own copy, so the address is read here and not from the server's answer. */
const asked = (name: string): string | null => new URLSearchParams(window.location.search).get(name);

export default function NewLog(props: Props) {
    const { t } = useText();
    const { company } = usePage<Shared>().props;
    const [noWork] = useState(() => asked('no_work') !== null);
    const state = company!.access.state;
    const closed = !company!.rights['logs.write'] || state === 'read_only' || state === 'suspended';

    return (
        <>
            <Head title={t(noWork ? 'today.no_work' : 'today.new_log')} />
            <Title>{t(noWork ? 'today.no_work' : 'today.new_log')}</Title>
            {closed ? (
                <Notice tone="gap">{t(company!.rights['logs.write'] ? 'access.read_only' : 'access.viewer')}</Notice>
            ) : props.projects.length === 0 ? (
                <Empty title={t('today.no_projects')} action={<ButtonLink href={to('/projects')}>{t('nav.projects')}</ButtonLink>}>
                    {t('today.no_projects_member')}
                </Empty>
            ) : noWork ? (
                <NoWork {...props} />
            ) : (
                <Record {...props} />
            )}
        </>
    );
}

function useProjectChoice({ projects }: Props) {
    const { project } = useText();

    return {
        first: projects.find((item) => item.id === asked('project')) ?? projects[0],
        options: projects.map((item) => ({ value: item.id, label: `${project(item)} (${item.code})` })),
    };
}

function NoWork(props: Props) {
    const { t, label } = useText();
    const { first, options } = useProjectChoice(props);

    return (
        <div className="sheet max-w-xl p-5 sm:p-6">
            <Form
                submit={t('no_work.save')}
                values={{ project_id: first.id, date: today(), shift: 'full_day' }}
                fields={[
                    { name: 'project_id', label: t('field.project'), type: 'select', options },
                    { name: 'date', label: t('field.date'), type: 'date' },
                    {
                        name: 'no_work_reason',
                        label: t('no_work.reason'),
                        type: 'select',
                        options: props.lists.no_work_reasons.map((value) => ({ value, label: label('no_work_reasons', value) })),
                    },
                    {
                        name: 'shift',
                        label: t('field.shift'),
                        type: 'select',
                        options: props.lists.shifts.map((value) => ({ value, label: label('shifts', value) })),
                    },
                    { name: 'capture_notes', label: t('no_work.note'), type: 'textarea', optional: true, max: 5000 },
                ]}
                onSend={async (values) => {
                    const log = await api<Log>('POST', 'logs', { body: { ...values, log_type: 'no_work', language: props.language } });
                    router.visit(to(`/logs/${log.id}`));
                }}
            >
                <p className="text-soft">{t('no_work.free')}</p>
            </Form>
        </div>
    );
}

function Record(props: Props) {
    const { t, locale, day, label, project: nameOf } = useText();
    const { props: shared } = usePage<Shared>();
    const { projects, lists, language } = props;
    const { first, options } = useProjectChoice(props);
    const [wanted] = useState(() => asked('draft'));
    const capture = useCapture(
        {
            owner: ownerOf(shared)!,
            log_id: null,
            more: false,
            project_id: first.id,
            project_name: nameOf(first),
            date: today(),
            shift: 'full_day',
            language,
            note: '',
            carry: false,
            finish: shared.company!.access.ai === 'none' ? 'write' : 'process',
        },
        wanted,
    );
    const { draft, media, change } = capture;
    const [busy, setBusy] = useState(false);
    const [asking, setAsking] = useState(false);
    const [sent, setSent] = useState<Draft | null>(null);
    const { act, busy: working, error } = useAct();
    const now = useSending();
    const { ai } = shared.company!.access;
    const noted = Boolean(draft?.note.trim());
    const empty = media.length === 0 && !noted;
    /** Is there something here that the AI can read? */
    const readable = ai === 'full' ? !empty : ai === 'text' && noted;

    useEffect(
        () =>
            onArrival((id, log, problem) => {
                if (id === sent?.id) {
                    if (problem) {
                        keepProblem(log.id, problem);
                    }
                    router.visit(to(`/logs/${log.id}`));
                }
            }),
        [sent],
    );

    if (!draft) {
        return null;
    }
    if (sent) {
        const waiting = now.waiting || now.id !== sent.id;

        return <Sent draft={sent} waiting={waiting} signedOut={now.signedOut} part={now.total > 0 ? now.done / now.total : 0} />;
    }

    const finish = (how: Draft['finish']) => void capture.finish({ finish: how }).then(setSent);
    async function byHand() {
        if (!empty) {
            return finish('write');
        }
        const log = await act('hand', () =>
            api<Log>('POST', 'logs', {
                body: {
                    project_id: draft!.project_id,
                    date: draft!.date,
                    shift: draft!.shift,
                    language: draft!.language,
                    carry_forward: draft!.carry,
                    manual: true,
                },
            }),
        );
        if (log) {
            await removeDraft(draft!.id);
            router.visit(to(`/logs/${log.id}`));
        }
    }

    return (
        <div className="grid gap-8 pb-8">
            {capture.resumed && !wanted && <Notice>{t('capture.resumed')}</Notice>}
            <div className="grid grid-cols-2 gap-4 *:first:col-span-2 sm:grid-cols-[1fr_auto_auto] sm:*:first:col-span-1">
                <FieldRow
                    field={{ name: 'project_id', label: t('field.project'), type: 'select', options }}
                    value={draft.project_id}
                    onChange={(id) => change({ project_id: id, project_name: nameOf(projects.find((item) => item.id === id)!) })}
                />
                <FieldRow
                    field={{ name: 'date', label: t('field.date'), type: 'date' }}
                    value={draft.date}
                    onChange={(date) => date && change({ date })}
                />
                <FieldRow
                    field={{
                        name: 'shift',
                        label: t('field.shift'),
                        type: 'select',
                        options: lists.shifts.map((value) => ({ value, label: label('shifts', value) })),
                    }}
                    value={draft.shift}
                    onChange={(shift) => change({ shift })}
                />
            </div>
            <Yesterday project={draft.project_id} date={draft.date} carry={draft.carry} onCarry={(carry) => change({ carry })} />
            <CapturePad
                capture={capture}
                limits={{ voice_seconds: lists.upload.voice_seconds, photos: shared.company!.access.photos_per_log }}
                voice={ai === 'full'}
                onBusy={setBusy}
            />
            <div className="grid gap-3 border-t border-line pt-6">
                {!empty && capture.stores && <p className="text-good">{t('capture.kept')}</p>}
                {error && (
                    <Notice tone="stop">
                        {error.text(locale)}{' '}
                        {error.details.log_id && (
                            <Link className="link" href={to(`/logs/${error.details.log_id}`)}>
                                {t('log.open_existing')}
                            </Link>
                        )}
                    </Notice>
                )}
                {ai !== 'none' && (
                    <>
                        <Button
                            className="min-h-14 text-lg"
                            disabled={!readable || busy || working !== null}
                            onClick={() => (shared.me!.consented || !navigator.onLine ? finish('process') : setAsking(true))}
                        >
                            {t(ai === 'full' ? 'capture.finish' : 'capture.finish_note')}
                        </Button>
                        <p className="text-center text-soft">
                            {readable
                                ? t('capture.what_next', { date: day(draft.date) })
                                : t(ai === 'full' ? 'capture.empty' : 'capture.empty_note')}
                        </p>
                    </>
                )}
                {(ai !== 'full' || empty) && (
                    <Button
                        look={ai === 'none' ? undefined : 'quiet'}
                        className={ai === 'none' ? 'min-h-14 text-lg' : undefined}
                        disabled={busy || working !== null}
                        onClick={() => void byHand()}
                    >
                        {t('capture.by_hand')}
                    </Button>
                )}
            </div>
            <Consent
                open={asking}
                onClose={() => setAsking(false)}
                onAgree={() => {
                    setAsking(false);
                    finish('process');
                }}
            />
        </div>
    );
}

/** What was planned yesterday, and the offer to start from yesterday's people and machines. */
function Yesterday({
    project,
    date,
    carry,
    onCarry,
}: {
    project: string;
    date: string;
    carry: boolean;
    onCarry: (carry: boolean) => void;
}) {
    const { t, day, amount } = useText();
    const [before, setBefore] = useState<Before | null>(null);
    useEffect(() => {
        const stop = new AbortController();
        setBefore(null);
        // Without a network there is simply no reminder.
        api<Before | null>('GET', `projects/${project}/carry-forward?date=${date}`, { signal: stop.signal }).then(
            setBefore,
            () => undefined,
        );

        return () => stop.abort();
    }, [project, date]);
    const rows = before ? before.manpower.length + before.equipment.length + before.issues.length : 0;
    if (!before || rows + before.next_day.length === 0) {
        return null;
    }

    return (
        <section className="rounded-xl bg-note-wash px-4 py-3" aria-label={t('yesterday.title', { date: day(before.date) })}>
            <h2 className="text-lg">{t('yesterday.title', { date: day(before.date) })}</h2>
            {before.next_day.length > 0 && (
                <>
                    <p className="mt-1 text-soft">{t('yesterday.plan')}</p>
                    <ul className="list-disc pl-5">
                        {before.next_day.map((item) => (
                            <li key={item.id}>{String(item.data.plan)}</li>
                        ))}
                    </ul>
                </>
            )}
            {rows > 0 && (
                <label className="mt-1 flex min-h-12 cursor-pointer items-center gap-3">
                    <input
                        type="checkbox"
                        className="size-5 shrink-0 accent-teal"
                        checked={carry}
                        onChange={(event) => onCarry(event.target.checked)}
                    />
                    <span>
                        {t('yesterday.carry')}{' '}
                        <span className="text-soft">
                            (
                            {t('yesterday.counts', {
                                people: amount(before.manpower.reduce((sum, item) => sum + Number(item.data.count ?? 0), 0)),
                                machines: before.equipment.length,
                                issues: before.issues.length,
                            })}
                            )
                        </span>
                    </span>
                </label>
            )}
        </section>
    );
}

function Sent({ draft, waiting, signedOut, part }: { draft: Draft; waiting: boolean; signedOut: boolean; part: number }) {
    const { t } = useText();

    return (
        <div className="sheet grid gap-4 px-5 py-10 text-center" role="status">
            <p className="font-display text-xl font-semibold">{t(waiting ? 'sent.kept' : 'sent.sending')}</p>
            <div className="mx-auto w-full max-w-sm">
                <Bar part={part} />
            </div>
            <p className="mx-auto max-w-md text-soft">{t(signedOut ? 'outbox.signed_out' : waiting ? 'sent.later' : 'sent.stay')}</p>
            <div className="flex flex-wrap justify-center gap-2">
                {waiting && <Button onClick={() => void retry(draft.id)}>{t('common.try_again')}</Button>}
                <ButtonLink look="plain" href={to('/today')}>
                    {t('sent.today')}
                </ButtonLink>
            </div>
        </div>
    );
}
