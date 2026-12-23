import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { FigureView } from '@/components/figure';
import { Form } from '@/components/form';
import { ButtonLink, Dialog, Empty, Notice, Title, Waiting } from '@/components/ui';
import { PlanTag, ProjectSelect, RecordRow } from '@/components/works';
import { api } from '@/lib/api';
import { today as now, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { dayNumber, span } from '@/lib/plan';
import { type Figure, query, type Rec, type RecordLine, show, useLoad } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    projects: ProjectName[];
    project: string | null;
    templates: { value: string; label: string }[];
}

type Tab = 'plan' | 's_curve' | 'phase_grid' | 'lookahead' | 'tasks';

/** Every record of a kind in one project. A plan is only right when it is whole. */
async function every(kind: string, project: string): Promise<RecordLine[]> {
    const all: RecordLine[] = [];
    for (let next: string | null = ''; next !== null;) {
        const page: { items: RecordLine[]; next_cursor: string | null } = await api(
            'GET',
            `records${query({ kind, project_id: project, cursor: next })}`,
        );
        all.push(...page.items);
        next = page.next_cursor;
    }

    return all;
}

export default function Schedule({ projects, project: asked }: Props) {
    const { t } = useText();
    const { access, rights } = usePage<Shared>().props.company!;
    const [project, setProject] = useState(projects.find((one) => one.id === asked)?.id ?? projects[0]?.id ?? '');
    const [tab, setTab] = useState<Tab>(access.parts.schedule ? 'plan' : 'tasks');
    const closed = ['read_only', 'suspended'].includes(access.state);
    const here = query({ project_id: project, new: '1' });
    const tabs: Tab[] = ['plan', 's_curve', 'phase_grid', 'lookahead', 'tasks'];

    return (
        <>
            <Head title={t('schedule.title')} />
            <Title
                note={t('schedule.note')}
                actions={
                    rights['plan.write'] &&
                    !closed &&
                    project !== '' && (
                        <>
                            {access.parts.activity && (
                                <ButtonLink href={to(`/books/activity${here}`)}>
                                    <Plus className="size-5" aria-hidden />
                                    {t('schedule.add_activity')}
                                </ButtonLink>
                            )}
                            <ButtonLink look="plain" href={to(`/books/milestone${here}`)}>
                                {t('schedule.add_milestone')}
                            </ButtonLink>
                        </>
                    )
                }
            >
                {t('schedule.title')}
            </Title>
            {projects.length === 0 ? (
                <Empty title={t('today.no_projects')} action={<ButtonLink href={to('/projects')}>{t('nav.projects')}</ButtonLink>} />
            ) : (
                <>
                    <div className="mb-4 max-w-md">
                        <ProjectSelect
                            projects={projects}
                            value={project}
                            onChange={(id) => {
                                setProject(id);
                                router.replace({
                                    url: to(`/schedule${query({ project_id: id })}`),
                                    preserveState: true,
                                    preserveScroll: true,
                                });
                            }}
                        />
                    </div>
                    <div role="tablist" aria-label={t('schedule.title')} className="mb-5 flex gap-1 overflow-x-auto border-b border-line">
                        {tabs.map((name) => (
                            <button
                                key={name}
                                type="button"
                                role="tab"
                                aria-selected={tab === name}
                                onClick={() => setTab(name)}
                                className="min-h-11 shrink-0 border-b-2 border-transparent px-3 font-medium text-soft aria-selected:border-teal aria-selected:text-ink"
                            >
                                {t(`schedule.${name}`)}
                            </button>
                        ))}
                    </div>
                    <div role="tabpanel">
                        {tab !== 'tasks' && !access.parts.schedule ? (
                            <Notice>
                                {t('works.not_in_plan')} <PlanTag plan="pro" />{' '}
                                <Link className="link" href={to('/plan')}>
                                    {t('access.see_plan')}
                                </Link>
                            </Notice>
                        ) : tab === 'plan' ? (
                            <Gantt key={project} project={project} change={rights['plan.write'] && !closed} />
                        ) : tab === 'tasks' ? (
                            <Tasks key={project} project={project} add={rights['site.write'] && !closed} />
                        ) : (
                            <Report key={project + tab} name={tab} project={project} />
                        )}
                    </div>
                </>
            )}
        </>
    );
}

function Report({ name, project }: { name: string; project: string }) {
    const { t } = useText();
    const { data, problem } = useLoad(() => api<Figure>('GET', `figures/${name}${query({ project_id: project })}`), [name, project]);
    if (problem) {
        return <Notice tone="stop">{problem}</Notice>;
    }
    if (!data) {
        return <Waiting>{t('common.loading')}</Waiting>;
    }

    return (
        <>
            {name === 'phase_grid' && <Tiles figure={data} />}
            <FigureView figure={data} />
        </>
    );
}

/** The parts of the work as a coloured sheet: the darker, the further. */
function Tiles({ figure }: { figure: Figure }) {
    const text = useText();
    const { t } = text;
    const rows = figure.tables[0]?.rows ?? [];
    if (rows.length === 0 || rows[0].done === undefined) {
        return null;
    }

    return (
        <ul className="mb-6 grid grid-cols-[repeat(auto-fill,minmax(8.5rem,1fr))] gap-2">
            {rows.map((row, n) => {
                const done = Number(row.done ?? 0);

                return (
                    <li key={n}>
                        <Link
                            href={row.href}
                            className={`relative block h-24 overflow-hidden rounded-xl border bg-sheet ${row.tone === 'bad' ? 'border-stop' : 'border-line'}`}
                        >
                            <span
                                aria-hidden
                                className="absolute inset-x-0 bottom-0"
                                style={{ height: `${done}%`, background: 'color-mix(in oklab, var(--chart-1) 34%, var(--sheet))' }}
                            />
                            <span className="relative flex h-full flex-col justify-between p-2.5">
                                <span className="line-clamp-2 text-sm leading-snug font-medium">{row.phase}</span>
                                <span className="flex items-baseline justify-between">
                                    <strong>{show(text, 'percent', done)}</strong>
                                    {row.tone === 'bad' && <span className="text-sm font-medium text-stop">{t('schedule.late')}</span>}
                                </span>
                            </span>
                        </Link>
                    </li>
                );
            })}
        </ul>
    );
}

const ROW = 44;

function Gantt({ project, change }: { project: string; change: boolean }) {
    const text = useText();
    const { t, month, num } = text;
    const [scale, setScale] = useState(1);
    const [open, setOpen] = useState<RecordLine | null>(null);
    const { data, problem, again } = useLoad(() => Promise.all([every('activity', project), every('milestone', project)]), [project]);
    if (problem) {
        return <Notice tone="stop">{problem}</Notice>;
    }
    if (!data) {
        return <Waiting>{t('common.loading')}</Waiting>;
    }
    const [activities, milestones] = data;
    if (activities.length === 0) {
        return (
            <Empty
                title={t('schedule.empty')}
                action={change && <ButtonLink href={to(`/projects/${project}`)}>{t('template.choose')}</ButtonLink>}
            >
                {t('schedule.empty_note')}
            </Empty>
        );
    }
    const today = now();
    const { from, days, months } = span(activities, milestones, today);
    const px = Math.max(2, 760 / days) * scale;
    const x = (date: string) => (dayNumber(date) - from) * px;
    const at = new Map(activities.map((one, n) => [one.id, n]));
    const height = (activities.length + milestones.length) * ROW;
    const late = (one: RecordLine) => Number(one.data.progress ?? 0) < 100 && String(one.data.ends) < today;
    const names = (one: RecordLine, extra: ReactNode) => (
        <li key={one.id} style={{ height: ROW }} className="border-b border-line">
            <Link href={to(`/records/${one.id}`)} className="flex h-full flex-col justify-center px-2 leading-tight hover:bg-sunk">
                <span className="truncate text-sm font-medium">{one.title}</span>
                <span className="truncate text-xs text-soft">{extra}</span>
            </Link>
        </li>
    );

    return (
        <>
            <div className="mb-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-soft">
                <label className="flex items-center gap-2">
                    {t('schedule.zoom')}
                    <input
                        type="range"
                        min={1}
                        max={8}
                        step={0.5}
                        value={scale}
                        onChange={(event) => setScale(Number(event.target.value))}
                        className="accent-teal"
                    />
                </label>
                <span className="inline-flex items-center gap-1.5">
                    <i aria-hidden className="h-2.5 w-5 rounded-xs bg-(--chart-1)" /> {t('schedule.done')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i aria-hidden className="h-1 w-5 rounded-xs bg-edge" /> {t('schedule.first_plan')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i aria-hidden className="h-2.5 w-5 rounded-xs border border-stop bg-stop-wash" /> {t('schedule.late')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <i aria-hidden className="size-2.5 rotate-45 bg-(--chart-2)" /> {t('schedule.milestone')}
                </span>
            </div>
            <div className="sheet flex overflow-hidden">
                <div className="w-36 shrink-0 border-r border-line sm:w-56">
                    <div className="h-9 border-b border-line bg-sunk" />
                    <ul>
                        {activities.map((one) =>
                            names(
                                one,
                                <>
                                    {show(text, 'percent', one.data.progress ?? 0)} ·{' '}
                                    {t('schedule.days', { n: num(Number(one.data.days)) })}
                                </>,
                            ),
                        )}
                        {milestones.map((one) => names(one, one.status_label))}
                    </ul>
                </div>
                <div className="min-w-0 flex-1 overflow-x-auto" tabIndex={0} role="group" aria-label={t('schedule.plan')}>
                    <div style={{ width: days * px }} className="relative">
                        <div className="relative h-9 border-b border-line bg-sunk text-xs text-soft">
                            {months.map(
                                (one, n) =>
                                    // A month needs room for its name.
                                    (n === 0 ? (months[1]?.at ?? 99) * px > 64 : true) &&
                                    (px * 30 > 52 || n % 3 === 1) && (
                                        <span
                                            key={one.date}
                                            className="absolute top-2 border-l border-line pl-1 whitespace-nowrap"
                                            style={{ left: one.at * px }}
                                        >
                                            {month(one.date)}
                                        </span>
                                    ),
                            )}
                        </div>
                        <div className="relative" style={{ height }}>
                            <svg width={days * px} height={height} className="absolute inset-0" aria-hidden>
                                {months.map((one) => (
                                    <line key={one.date} x1={one.at * px} x2={one.at * px} y1={0} y2={height} stroke="var(--line)" />
                                ))}
                                {[...activities, ...milestones].map((one, n) => (
                                    <line
                                        key={one.id}
                                        x1={0}
                                        x2={days * px}
                                        y1={(n + 1) * ROW - 0.5}
                                        y2={(n + 1) * ROW - 0.5}
                                        stroke="var(--line)"
                                    />
                                ))}
                                {activities.flatMap((one, n) =>
                                    ((one.data.after as string[] | null) ?? []).map((id) => {
                                        const before = at.get(id);
                                        if (before === undefined) {
                                            return null;
                                        }
                                        const [x1, y1] = [x(String(activities[before].data.ends)) + px, before * ROW + ROW / 2];
                                        const [x2, y2] = [x(String(one.data.starts)), n * ROW + ROW / 2];
                                        const turn = Math.max(x1 + 5, Math.min(x2 - 5, x1 + 5));

                                        return (
                                            <g key={id + one.id} fill="none" stroke="var(--edge)">
                                                <path d={`M${x1} ${y1}H${turn}V${y2 + (y1 < y2 ? -14 : 14)}H${x2 - 5}V${y2}H${x2}`} />
                                                <path d={`M${x2 - 4} ${y2 - 3}L${x2} ${y2}L${x2 - 4} ${y2 + 3}`} />
                                            </g>
                                        );
                                    }),
                                )}
                                <line
                                    x1={x(today)}
                                    x2={x(today)}
                                    y1={0}
                                    y2={height}
                                    stroke="var(--stop)"
                                    strokeWidth={1.5}
                                    strokeDasharray="4 3"
                                />
                            </svg>
                            {activities.map((one, n) => {
                                const done = Number(one.data.progress ?? 0);
                                const width = Math.max(px * Number(one.data.days), 6);

                                return (
                                    <button
                                        key={one.id}
                                        type="button"
                                        onClick={() => setOpen(one)}
                                        style={{ left: x(String(one.data.starts)), top: n * ROW, width, height: ROW }}
                                        className="absolute flex items-center"
                                        aria-label={`${one.title}, ${show(text, 'date', one.data.starts)} – ${show(text, 'date', one.data.ends)}, ${show(text, 'percent', done)}`}
                                    >
                                        <span
                                            className={`relative block h-5 w-full overflow-hidden rounded-sm border ${late(one) ? 'border-stop bg-stop-wash' : 'border-(--chart-1) bg-good-wash'}`}
                                        >
                                            <span className="absolute inset-y-0 left-0 bg-(--chart-1)" style={{ width: `${done}%` }} />
                                        </span>
                                    </button>
                                );
                            })}
                            {activities.map(
                                (one, n) =>
                                    typeof one.data.base_starts === 'string' &&
                                    (one.data.base_starts !== one.data.starts || one.data.base_ends !== one.data.ends) && (
                                        <span
                                            key={one.id}
                                            aria-hidden
                                            className="absolute h-1 rounded-xs bg-edge"
                                            style={{
                                                left: x(one.data.base_starts),
                                                top: n * ROW + ROW - 8,
                                                width: Math.max(4, x(String(one.data.base_ends)) - x(one.data.base_starts) + px),
                                            }}
                                        />
                                    ),
                            )}
                            {milestones.map((one, n) => (
                                <Link
                                    key={one.id}
                                    href={to(`/records/${one.id}`)}
                                    aria-label={`${one.title}, ${show(text, 'date', one.data.date)}`}
                                    className="absolute grid size-11 place-items-center"
                                    style={{ left: x(String(one.data.date)) - 22, top: (activities.length + n) * ROW }}
                                >
                                    <i
                                        aria-hidden
                                        className={`size-3.5 rotate-45 ${one.status === 'reached' ? 'bg-(--chart-1)' : String(one.data.date) < today ? 'bg-stop' : 'bg-(--chart-2)'}`}
                                    />
                                </Link>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
            <Dialog title={open?.title ?? ''} open={open !== null} onClose={() => setOpen(null)}>
                {open && (
                    <div className="grid gap-4">
                        <p className="text-soft">
                            {show(text, 'date', open.data.starts)} – {show(text, 'date', open.data.ends)}
                        </p>
                        {change ? (
                            <Form
                                columns
                                values={{ progress: open.data.progress, starts: open.data.starts, days: open.data.days }}
                                fields={[
                                    {
                                        name: 'progress',
                                        label: t('schedule.progress'),
                                        type: 'number',
                                        optional: true,
                                        wide: true,
                                        hint: t('schedule.progress_hint'),
                                    },
                                    { name: 'starts', label: t('schedule.starts'), type: 'date' },
                                    { name: 'days', label: t('schedule.length'), type: 'number' },
                                ]}
                                onSend={async (values) => {
                                    await api<Rec>('PATCH', `records/${open.id}`, {
                                        body: { data: values, lock_version: open.lock_version },
                                    });
                                    setOpen(null);
                                    again();
                                }}
                            />
                        ) : (
                            <p>{show(text, 'percent', open.data.progress ?? 0)}</p>
                        )}
                        <Link className="link" href={to(`/records/${open.id}`)}>
                            {t('works.open_whole')}
                        </Link>
                    </div>
                )}
            </Dialog>
        </>
    );
}

function Tasks({ project, add }: { project: string; add: boolean }) {
    const { t } = useText();
    const { data, problem } = useLoad(() => Promise.all([every('task', project), every('milestone', project)]), [project]);
    if (problem) {
        return <Notice tone="stop">{problem}</Notice>;
    }
    if (!data) {
        return <Waiting>{t('common.loading')}</Waiting>;
    }
    const open = data[0].filter((one) => one.status !== 'closed');

    return (
        <div className="grid gap-6">
            <section>
                <div className="mb-3 flex items-center justify-between gap-3">
                    <h2 className="text-lg">{t('schedule.open_tasks')}</h2>
                    {add && (
                        <ButtonLink look="plain" href={to(`/books/task${query({ project_id: project, new: '1' })}`)}>
                            <Plus className="size-5" aria-hidden />
                            {t('schedule.add_task')}
                        </ButtonLink>
                    )}
                </div>
                {open.length === 0 ? (
                    <p className="sheet px-4 py-6 text-center text-soft">{t('works.nothing')}</p>
                ) : (
                    <ul className="sheet divide-y divide-line overflow-hidden">
                        {open.map((one) => (
                            <RecordRow key={one.id} record={one} extra={one.refs[String(one.data.person)]?.title} />
                        ))}
                    </ul>
                )}
            </section>
            <section>
                <h2 className="mb-3 text-lg">{t('schedule.milestones')}</h2>
                {data[1].length === 0 ? (
                    <p className="sheet px-4 py-6 text-center text-soft">{t('works.nothing')}</p>
                ) : (
                    <ul className="sheet divide-y divide-line overflow-hidden">
                        {data[1].map((one) => (
                            <RecordRow key={one.id} record={one} />
                        ))}
                    </ul>
                )}
            </section>
        </div>
    );
}
