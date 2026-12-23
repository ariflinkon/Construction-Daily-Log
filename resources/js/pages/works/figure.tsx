import { Head, router, usePage } from '@inertiajs/react';
import { FileSpreadsheet, FileText } from 'lucide-react';
import { useState } from 'react';
import { FigureView } from '@/components/figure';
import { Form } from '@/components/form';
import { Button, ButtonAnchor, ButtonLink, Dialog, Notice, Title } from '@/components/ui';
import { PlanTag, ProjectSelect } from '@/components/works';
import { api } from '@/lib/api';
import { today, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { type Choice, type Figure, type FigureName, query, useLoad } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    about: FigureName;
    figure: Figure | null;
    problem: string | null;
    filters: { project_id?: string; from?: string; to?: string; subject_id?: string };
    projects: ProjectName[];
}

/** These look at today and not at a period. */
const NOW = [
    'todo',
    'risk',
    'dues',
    'final_cost',
    'partners',
    'final_account',
    'boq',
    'orders',
    's_curve',
    'lookahead',
    'phase_grid',
    'liability',
    'handover',
    'flats',
    'cash_forecast',
    'saved',
    'quotes',
    'stock',
    'subcontractors',
];

/** One report: filters, numbers, charts and tables, and the same as a file. */
export default function FigurePage({ about, figure, problem, filters, projects }: Props) {
    const { t, locale } = useText();
    const { access } = usePage<Shared>().props.company!;
    const [tally, setTally] = useState(false);
    const { data: subjects } = useLoad(
        () =>
            about.subjects.length > 0 && about.open
                ? api<{ items: Choice[] }>('GET', `choices${query({ kinds: about.subjects.join(','), project_id: filters.project_id })}`)
                : Promise.resolve({ items: [] }),
        [about.name, filters.project_id],
    );
    const go = (change: Partial<Props['filters']>) =>
        router.get(
            to(`/figures/${about.name}${query({ ...filters, ...change })}`),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const file = (format: string) => to(`/api/v1/figures/${about.name}/file${query({ ...filters, format, language: locale })}`);
    const period = !NOW.includes(about.name);

    return (
        <>
            <Head title={about.title} />
            <Title
                note={about.about}
                actions={
                    figure && (
                        <>
                            <ButtonAnchor look="plain" href={file('pdf')} target="_blank" rel="noreferrer">
                                <FileText className="size-5" aria-hidden />
                                PDF
                            </ButtonAnchor>
                            {access.parts.excel && (
                                <>
                                    <ButtonAnchor look="plain" href={file('xlsx')}>
                                        <FileSpreadsheet className="size-5" aria-hidden />
                                        Excel
                                    </ButtonAnchor>
                                    <ButtonAnchor look="plain" href={file('csv')}>
                                        CSV
                                    </ButtonAnchor>
                                    {about.name === 'cashbook' && (
                                        <Button look="plain" onClick={() => setTally(true)}>
                                            Tally
                                        </Button>
                                    )}
                                </>
                            )}
                        </>
                    )
                }
            >
                {about.title}
            </Title>
            {!figure ? (
                <Notice>
                    <p>{problem ?? t('works.not_in_plan')}</p>
                    <p className="mt-2 flex flex-wrap items-center gap-2">
                        <PlanTag plan={about.plan} />
                        <ButtonLink look="quiet" href={to('/plan')}>
                            {t('access.see_plan')}
                        </ButtonLink>
                    </p>
                </Notice>
            ) : (
                <>
                    <div className="no-print mb-6 grid grid-cols-2 gap-3 md:grid-cols-4">
                        <div className="col-span-2">
                            <ProjectSelect
                                projects={projects}
                                value={filters.project_id ?? ''}
                                all={t('works.all_projects')}
                                onChange={(id) => go({ project_id: id })}
                            />
                        </div>
                        {about.subjects.length > 0 && (
                            <label className="col-span-2">
                                <span className="mb-1 block font-medium">{t('works.about_whom')}</span>
                                <select
                                    className="field"
                                    value={filters.subject_id ?? ''}
                                    onChange={(event) => go({ subject_id: event.target.value })}
                                >
                                    <option value="">{t('works.all')}</option>
                                    {(subjects?.items ?? []).map((one) => (
                                        <option key={one.id} value={one.id}>
                                            {one.title}
                                        </option>
                                    ))}
                                </select>
                            </label>
                        )}
                        {period && (
                            <>
                                <label>
                                    <span className="mb-1 block font-medium">{t('field.from')}</span>
                                    <input
                                        type="date"
                                        className="field"
                                        value={figure.from}
                                        onChange={(event) => event.target.value && go({ from: event.target.value, to: figure.to })}
                                    />
                                </label>
                                <label>
                                    <span className="mb-1 block font-medium">{t('field.to')}</span>
                                    <input
                                        type="date"
                                        className="field"
                                        value={figure.to}
                                        onChange={(event) => event.target.value && go({ to: event.target.value, from: figure.from })}
                                    />
                                </label>
                            </>
                        )}
                    </div>
                    <FigureView figure={figure} />
                </>
            )}
            <Dialog title={t('tally.title')} open={tally} onClose={() => setTally(false)}>
                <Form
                    fields={[
                        { name: 'from', label: t('field.from'), type: 'date' },
                        { name: 'to', label: t('field.to'), type: 'date' },
                    ]}
                    values={{ from: figure?.from ?? today(), to: figure?.to ?? today() }}
                    submit={t('tally.download')}
                    onSend={async (values) => {
                        window.location.assign(to(`/api/v1/books/tally${query(values)}`));
                        setTally(false);
                    }}
                >
                    <p className="text-soft">{t('tally.note')}</p>
                </Form>
            </Dialog>
        </>
    );
}
