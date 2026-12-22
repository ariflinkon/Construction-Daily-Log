import { Head, router, usePage } from '@inertiajs/react';
import { FileSpreadsheet, Plus } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { RecordForm, type Start } from '@/components/record-form';
import { Button, ButtonAnchor, ButtonLink, Empty, Notice, Title, Waiting } from '@/components/ui';
import { PlanTag, ProjectSelect, RecordRow } from '@/components/works';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { query, type RecordLine, useKinds, useLoad } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    kind: string;
    projects: ProjectName[];
    filters: { project_id?: string; status?: string; party_id?: string; ref_id?: string; new?: string; from_id?: string };
}

/** Right to write by the area of a kind. The server decides; this only hides a button that would be refused. */
export function mayWrite(kind: string, area: string, rights: NonNullable<Shared['company']>['rights']): boolean {
    if (['checkin'].includes(kind)) {
        return true;
    }
    if (['party', 'expense', 'advance'].includes(kind)) {
        return rights['site.write'] || rights['money.see'] || rights['party.write'];
    }

    return (
        {
            money: rights['money.see'],
            people: rights['people.write'],
            store: rights['store.write'] || rights['site.write'] || rights['money.see'],
            sub: rights['site.write'] || rights['money.see'],
            contract: rights['plan.write'] || rights['site.write'] || rights['money.see'],
            schedule: rights['site.write'],
            quality: rights['site.write'],
            papers: rights['site.write'],
            client: rights['plan.write'] || rights['money.see'],
        }[area] ?? false
    );
}

/** The list of one kind of record, and the form for a new one. */
export default function Book({ kind: name, projects, filters }: Props) {
    const { t } = useText();
    const { access, rights } = usePage<Shared>().props.company!;
    const { data: kinds, problem: broken } = useKinds();
    const kind = kinds?.[name];
    const closed = ['read_only', 'suspended'].includes(access.state);
    const open = access.parts[name] ?? false;
    const [project, setProject] = useState(filters.project_id ?? '');
    const [status, setStatus] = useState(filters.status ?? '');
    const [words, setWords] = useState('');
    const [search, setSearch] = useState('');
    const [from, setFrom] = useState('');
    const [until, setUntil] = useState('');
    const [adding, setAdding] = useState(filters.new !== undefined || filters.from_id !== undefined);
    const [more, setMore] = useState<{ items: RecordLine[]; next: string | null } | null>(null);
    const { act, busy, problem: wrong } = useAct();
    const which = query({
        kind: name,
        project_id: project,
        status,
        from,
        to: until,
        q: search,
        party_id: filters.party_id,
        ref_id: filters.ref_id,
    });
    const { data, problem } = useLoad(() => api<{ items: RecordLine[]; next_cursor: string | null }>('GET', `records${which}`), [which]);
    useEffect(() => setMore(null), [data]);
    useEffect(() => {
        const wait = setTimeout(() => setSearch(words.trim()), 350);

        return () => clearTimeout(wait);
    }, [words]);
    // Out of another record: a payment out of a bill, for example.
    const { data: start, problem: startProblem } = useLoad<Start | null>(
        () =>
            filters.from_id
                ? api<Start>('GET', `prefill${query({ kind: name, project_id: filters.project_id, from_id: filters.from_id })}`)
                : Promise.resolve(null),
        [name, filters.from_id],
    );
    // The number and the price of a won tender come along in the address.
    const tender = useMemo<Partial<Start> | undefined>(() => {
        const given = new URLSearchParams(window.location.search);

        return name === 'contract' && given.get('tender')
            ? { data: { tender: given.get('tender'), amount: Number(given.get('amount')) || null } }
            : undefined;
    }, [name]);
    const templates = useMemo(
        () => (name === 'letter' ? (kind?.fields.find((field) => field.name === 'template')?.options ?? []) : []),
        [name, kind],
    );
    const items = [...(data?.items ?? []), ...(more?.items ?? [])];
    const next = more ? more.next : (data?.next_cursor ?? null);

    if (broken) {
        return <Notice tone="stop">{broken}</Notice>;
    }
    if (!kind) {
        return <Waiting>{t('common.loading')}</Waiting>;
    }
    const canAdd = open && !closed && mayWrite(name, kind.area, rights);

    return (
        <>
            <Head title={kind.many} />
            <Title
                note={kind.note}
                actions={
                    !adding && (
                        <>
                            {name === 'boq' && canAdd && (
                                <ButtonLink look="plain" href={to(`/boq/import${query({ project_id: project })}`)}>
                                    {t('boq.title')}
                                </ButtonLink>
                            )}
                            {name === 'rebar' && (
                                <ButtonLink look="plain" href={to('/calculator')}>
                                    {t('calculator.title')}
                                </ButtonLink>
                            )}
                            {access.parts.excel && items.length > 0 && (
                                <ButtonAnchor look="plain" href={to(`/api/v1/records-file${which}`)}>
                                    <FileSpreadsheet className="size-5" aria-hidden />
                                    Excel
                                </ButtonAnchor>
                            )}
                            {canAdd &&
                                (name === 'attendance' ? (
                                    <ButtonLink href={to(`/attendance${query({ project_id: project })}`)}>
                                        <Plus className="size-5" aria-hidden />
                                        {t('works.add_new')}
                                    </ButtonLink>
                                ) : (
                                    <Button onClick={() => setAdding(true)}>
                                        <Plus className="size-5" aria-hidden />
                                        {t('works.add_new')}
                                    </Button>
                                ))}
                        </>
                    )
                }
            >
                {kind.many}
            </Title>
            {!open && (
                <Notice className="mb-5">
                    <span className="mr-2">{t('works.not_in_plan')}</span>
                    <PlanTag plan={kind.plan} />{' '}
                    <ButtonLink look="quiet" href={to('/plan')}>
                        {t('access.see_plan')}
                    </ButtonLink>
                </Notice>
            )}
            {adding && canAdd ? (
                <section className="sheet mb-8 p-4 sm:p-6">
                    <h2 className="mb-4 text-xl">
                        {t('works.add_new')}: {kind.label}
                    </h2>
                    {startProblem && <Notice tone="stop">{startProblem}</Notice>}
                    {templates.length > 0 && <LetterStart project={project} templates={templates} projects={projects} />}
                    {name !== 'letter' &&
                        (filters.from_id && !start ? (
                            !startProblem && <Waiting>{t('common.loading')}</Waiting>
                        ) : (
                            <RecordForm
                                kind={name}
                                projects={projects}
                                project={project || null}
                                start={start ?? tender}
                                onDone={(record) =>
                                    router.visit(to(name === 'drawing' ? `/drawings/${record.id}` : `/records/${record.id}`))
                                }
                                onCancel={() => setAdding(false)}
                            />
                        ))}
                </section>
            ) : (
                <>
                    <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                        {kind.scope !== 'company' && (
                            <div className="col-span-2">
                                <ProjectSelect projects={projects} value={project} all={t('works.all_projects')} onChange={setProject} />
                            </div>
                        )}
                        <label className="col-span-2">
                            <span className="mb-1 block font-medium">{t('works.search')}</span>
                            <input className="field" type="search" value={words} onChange={(event) => setWords(event.target.value)} />
                        </label>
                        {kind.statuses.length > 1 && (
                            <label className="col-span-2 md:col-span-1">
                                <span className="mb-1 block font-medium">{t('field.status')}</span>
                                <select className="field" value={status} onChange={(event) => setStatus(event.target.value)}>
                                    <option value="">{t('works.all')}</option>
                                    {kind.statuses.map((one) => (
                                        <option key={one.value} value={one.value}>
                                            {one.label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {kind.date && (
                            <>
                                <label>
                                    <span className="mb-1 block font-medium">{t('field.from')}</span>
                                    <input type="date" className="field" value={from} onChange={(event) => setFrom(event.target.value)} />
                                </label>
                                <label>
                                    <span className="mb-1 block font-medium">{t('field.to')}</span>
                                    <input type="date" className="field" value={until} onChange={(event) => setUntil(event.target.value)} />
                                </label>
                            </>
                        )}
                    </div>
                    {problem ? (
                        <Notice tone="stop">{problem}</Notice>
                    ) : !data ? (
                        <Waiting>{t('common.loading')}</Waiting>
                    ) : items.length === 0 ? (
                        <Empty title={t(which.includes('&') ? 'works.nothing_found' : 'works.nothing_yet')}>
                            {canAdd ? t('works.first_note') : undefined}
                        </Empty>
                    ) : (
                        <>
                            <ul className="sheet divide-y divide-line overflow-hidden">
                                {items.map((record) => (
                                    <RecordRow
                                        key={record.id}
                                        record={record}
                                        steps={kind.statuses.length > 1}
                                        extra={
                                            kind.statuses.length === 1 && record.data.type
                                                ? kind.fields
                                                      .find((field) => field.name === 'type')
                                                      ?.options?.find((option) => option.value === record.data.type)?.label
                                                : undefined
                                        }
                                    />
                                ))}
                            </ul>
                            {next && (
                                <Button
                                    look="plain"
                                    className="mt-4"
                                    disabled={busy !== null}
                                    onClick={() =>
                                        void act('more', () =>
                                            api<{ items: RecordLine[]; next_cursor: string | null }>(
                                                'GET',
                                                `records${which}&cursor=${encodeURIComponent(next)}`,
                                            ),
                                        ).then(
                                            (answer) =>
                                                answer &&
                                                setMore((old) => ({
                                                    items: [...(old?.items ?? []), ...answer.items],
                                                    next: answer.next_cursor,
                                                })),
                                        )
                                    }
                                >
                                    {t('works.more')}
                                </Button>
                            )}
                            {wrong && <Notice tone="stop">{wrong}</Notice>}
                        </>
                    )}
                </>
            )}
        </>
    );
}

/** A letter begins with its kind and language, and then the text is written out. */
function LetterStart({
    project: first,
    projects,
    templates,
}: {
    project: string;
    projects: ProjectName[];
    templates: { value: string; label: string }[];
}) {
    const { t, locale } = useText();
    const [project, setProject] = useState(first);
    const [template, setTemplate] = useState(templates[0].value);
    const [language, setLanguage] = useState<string>(locale);
    const { act, busy, problem } = useAct();
    const [start, setStart] = useState<Start | null>(null);
    if (start) {
        return (
            <RecordForm
                kind="letter"
                projects={projects}
                project={project || null}
                start={start}
                onDone={(record) => router.visit(to(`/records/${record.id}`))}
                onCancel={() => setStart(null)}
            />
        );
    }

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <ProjectSelect projects={projects} value={project} all={t('works.whole_company')} onChange={setProject} />
            <label>
                <span className="mb-1 block font-medium">{t('letter.kind')}</span>
                <select className="field" value={template} onChange={(event) => setTemplate(event.target.value)}>
                    {templates.map((one) => (
                        <option key={one.value} value={one.value}>
                            {one.label}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                <span className="mb-1 block font-medium">{t('letter.language')}</span>
                <select className="field" value={language} onChange={(event) => setLanguage(event.target.value)}>
                    <option value="bn">বাংলা</option>
                    <option value="en">English</option>
                </select>
            </label>
            <div className="self-end">
                <Button
                    disabled={busy !== null}
                    onClick={() =>
                        void act('start', () =>
                            api<Start>('GET', `prefill${query({ kind: 'letter', project_id: project, template, language })}`),
                        ).then((answer) => answer && setStart(answer))
                    }
                >
                    {t('letter.write')}
                </Button>
            </div>
            {problem && <Notice tone="stop">{problem}</Notice>}
        </div>
    );
}
