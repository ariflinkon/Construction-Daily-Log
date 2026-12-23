import { Head, Link, usePage } from '@inertiajs/react';
import { FileText, UserPlus } from 'lucide-react';
import { useEffect, useState } from 'react';
import { RecordForm, type Start } from '@/components/record-form';
import { Button, ButtonLink, Dialog, Empty, Notice, Title, Waiting } from '@/components/ui';
import { ProjectSelect, StatusTag } from '@/components/works';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { readNumber } from '@/lib/numbers';
import { to } from '@/lib/path';
import { type Data, query, type Rec, type RecordLine, type Refs, show, useLoad } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    projects: ProjectName[];
    project: string | null;
    today: string;
}

interface Sheet {
    record: Rec | null;
    lines: Data[];
    refs: Refs;
}

const DAYS = ['full', 'half', 'absent'] as const;

/** The muster roll of one day: one press for each worker. */
export default function Attendance({ projects, project: asked, today }: Props) {
    const { t, num } = useText();
    const { access, rights } = usePage<Shared>().props.company!;
    const [project, setProject] = useState(projects.find((one) => one.id === asked)?.id ?? projects[0]?.id ?? '');
    const [day, setDay] = useState(today);
    const [adding, setAdding] = useState(false);
    const [saved, setSaved] = useState(false);
    const [sheet, setSheet] = useState<Sheet | null>(null);
    const { act, busy, problem: wrong } = useAct();
    const closed = ['read_only', 'suspended'].includes(access.state) || !rights['people.write'];
    const { data, problem, again } = useLoad<Sheet>(async () => {
        if (project === '') {
            return { record: null, lines: [], refs: {} };
        }
        const { items } = await api<{ items: RecordLine[] }>(
            'GET',
            `records${query({ kind: 'attendance', project_id: project, from: day, to: day })}`,
        );
        const record = items[0] ? await api<Rec>('GET', `records/${items[0].id}`) : null;
        if (closed) {
            return { record, lines: record?.lines.workers ?? [], refs: record?.refs ?? {} };
        }
        // Workers who came to the list later are offered too.
        const start = await api<Start>('GET', `prefill${query({ kind: 'attendance', project_id: project })}`);
        const have = record?.lines.workers ?? [];
        const rest =
            record?.can.change === false
                ? []
                : (start.lines.workers ?? []).filter((line) => !have.some((one) => one.worker === line.worker));

        return {
            record,
            lines: [...have, ...rest.map((line) => (record ? { ...line, day: '' } : line))],
            refs: { ...start.refs, ...record?.refs },
        };
    }, [project, day]);
    useEffect(() => setSheet(data), [data]);
    useEffect(() => setSaved(false), [project, day]);
    const set = (n: number, change: Data) => {
        setSaved(false);
        setSheet((old) => old && { ...old, lines: old.lines.map((line, at) => (at === n ? { ...line, ...change } : line)) });
    };
    const locked = closed || sheet?.record?.can.change === false;
    const count = (what: string) => sheet?.lines.filter((line) => line.day === what).length ?? 0;
    const save = () =>
        act('save', async () => {
            const lines = {
                workers: sheet!.lines
                    .filter((line) => line.day)
                    .map(({ worker, day: part, overtime, wage, overtime_rate, note }) => ({
                        worker,
                        day: part,
                        overtime: typeof overtime === 'string' ? readNumber(overtime) : (overtime ?? null),
                        note: note ?? null,
                        ...(rights['money.see'] || !sheet!.record ? { wage: wage ?? null, overtime_rate: overtime_rate ?? null } : {}),
                    })),
            };
            const record = sheet!.record;
            await (record
                ? api<Rec>('PATCH', `records/${record.id}`, { body: { data: { date: day }, lines, lock_version: record.lock_version } })
                : api<Rec>('POST', 'records', { body: { kind: 'attendance', project_id: project, data: { date: day }, lines } }));
            setSaved(true);
            again();
        });

    return (
        <>
            <Head title={t('attendance.title')} />
            <Title
                note={t('attendance.note')}
                actions={
                    <>
                        {rights['money.see'] && (
                            <ButtonLink look="plain" href={to(`/figures/wages${query({ project_id: project })}`)}>
                                <FileText className="size-5" aria-hidden />
                                {t('attendance.wage_sheet')}
                            </ButtonLink>
                        )}
                        <ButtonLink look="plain" href={to(`/books/advance${query({ project_id: project, new: '1' })}`)}>
                            {t('attendance.khoraki')}
                        </ButtonLink>
                    </>
                }
            >
                {t('attendance.title')}
            </Title>
            {projects.length === 0 ? (
                <Empty title={t('today.no_projects')} action={<ButtonLink href={to('/projects')}>{t('nav.projects')}</ButtonLink>} />
            ) : (
                <>
                    <div className="mb-5 grid gap-3 sm:grid-cols-2">
                        <ProjectSelect projects={projects} value={project} onChange={setProject} />
                        <label>
                            <span className="mb-1 block font-medium">{t('field.date')}</span>
                            <input
                                type="date"
                                max={today}
                                className="field"
                                value={day}
                                onChange={(event) => event.target.value && setDay(event.target.value)}
                            />
                        </label>
                    </div>
                    {problem ? (
                        <Notice tone="stop">{problem}</Notice>
                    ) : !sheet ? (
                        <Waiting>{t('common.loading')}</Waiting>
                    ) : (
                        <>
                            {sheet.record && (
                                <p className="mb-3 flex flex-wrap items-center gap-2">
                                    <StatusTag record={sheet.record} />
                                    <Link className="link" href={to(`/records/${sheet.record.id}`)}>
                                        {t('attendance.see', { number: num(sheet.record.number) })}
                                    </Link>
                                </p>
                            )}
                            {sheet.lines.length === 0 ? (
                                <Empty
                                    title={t('attendance.none')}
                                    action={!closed && <Button onClick={() => setAdding(true)}>{t('attendance.add_worker')}</Button>}
                                >
                                    {t('attendance.none_note')}
                                </Empty>
                            ) : (
                                <>
                                    <ul className="sheet divide-y divide-line">
                                        {sheet.lines.map((line, n) => {
                                            const name = sheet.refs[String(line.worker)]?.title ?? '—';

                                            return (
                                                <li
                                                    key={String(line.worker)}
                                                    className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-2.5"
                                                >
                                                    <span className="min-w-0 flex-1 basis-40 font-medium wrap-anywhere">{name}</span>
                                                    <span
                                                        role="radiogroup"
                                                        aria-label={name}
                                                        className="flex overflow-hidden rounded-xl border border-edge"
                                                    >
                                                        {DAYS.map((part) => (
                                                            <label
                                                                key={part}
                                                                className={`flex min-h-11 min-w-16 cursor-pointer items-center justify-center px-3 text-sm font-medium has-focus-visible:outline-3 has-focus-visible:-outline-offset-2 has-focus-visible:outline-teal ${line.day === part ? { full: 'bg-teal text-on-teal', half: 'bg-gap-wash text-gap', absent: 'bg-stop-wash text-stop' }[part] : ''}`}
                                                            >
                                                                <input
                                                                    type="radio"
                                                                    name={`day-${n}`}
                                                                    className="sr-only"
                                                                    disabled={locked}
                                                                    checked={line.day === part}
                                                                    onChange={() => set(n, { day: part })}
                                                                />
                                                                {t(`attendance.${part}`)}
                                                            </label>
                                                        ))}
                                                    </span>
                                                    <label className="flex items-center gap-2 text-sm">
                                                        {t('attendance.overtime')}
                                                        <input
                                                            className="field w-20"
                                                            inputMode="decimal"
                                                            disabled={locked}
                                                            value={
                                                                typeof line.overtime === 'number'
                                                                    ? num(line.overtime)
                                                                    : String(line.overtime ?? '')
                                                            }
                                                            onChange={(event) => set(n, { overtime: event.target.value })}
                                                        />
                                                    </label>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                    <div className="mt-4 flex flex-wrap items-center gap-3">
                                        <p className="mr-auto">
                                            {t('attendance.count', { full: count('full'), half: count('half'), absent: count('absent') })}
                                            {sheet.record?.amount != null && <Amount value={sheet.record.amount} />}
                                        </p>
                                        {!locked && (
                                            <>
                                                <Button look="plain" onClick={() => setAdding(true)}>
                                                    <UserPlus className="size-5" aria-hidden />
                                                    {t('attendance.add_worker')}
                                                </Button>
                                                <Button disabled={busy !== null} onClick={() => void save()}>
                                                    {t(busy ? 'common.saving' : 'common.save')}
                                                </Button>
                                            </>
                                        )}
                                        {saved && (
                                            <span role="status" className="text-good">
                                                {t('common.saved')}
                                            </span>
                                        )}
                                    </div>
                                </>
                            )}
                            {wrong && (
                                <Notice tone="stop" className="mt-4">
                                    {wrong}
                                </Notice>
                            )}
                        </>
                    )}
                </>
            )}
            <Dialog title={t('attendance.add_worker')} open={adding} onClose={() => setAdding(false)}>
                <RecordForm
                    kind="worker"
                    projects={projects}
                    project={project}
                    start={NEW}
                    onDone={(worker) => {
                        setAdding(false);
                        // What was marked already stays marked.
                        setSheet(
                            (old) =>
                                old && {
                                    ...old,
                                    refs: { ...old.refs, [worker.id]: { title: worker.title, kind: 'worker' } },
                                    lines: [
                                        ...old.lines,
                                        { worker: worker.id, day: 'full', overtime: null, wage: worker.data.wage, overtime_rate: null },
                                    ],
                                },
                        );
                    }}
                />
            </Dialog>
        </>
    );
}

const NEW: Partial<Start> = { data: { active: true }, lines: {} };

function Amount({ value }: { value: number }) {
    const text = useText();

    return <strong className="ml-3">৳{show(text, 'money', value)}</strong>;
}
