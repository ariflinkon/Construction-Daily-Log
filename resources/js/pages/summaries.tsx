import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Form } from '@/components/form';
import { ReportCard, useBuiltReport } from '@/components/report';
import { Button, Empty, Notice, Section, Title, Waiting } from '@/components/ui';
import { refresh } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Locale, ProjectName, Report } from '@/types';

/** The first day of the seven days or the month that ends on this day. */
export function firstDay(last: string, type: string): string {
    const day = new Date(`${last}T06:00:00Z`);
    const [year, month, date] = [day.getUTCFullYear(), day.getUTCMonth(), day.getUTCDate()];
    const length = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
    const first =
        type === 'weekly'
            ? [year, month, date - 6]
            : date === length
              ? [year, month, 1]
              : [year, month - 1, Math.min(date, new Date(Date.UTC(year, month, 0)).getUTCDate()) + 1];

    return new Date(Date.UTC(first[0], first[1], first[2])).toISOString().slice(0, 10);
}

/** Weekly and monthly reports, added up from approved logs. */
export default function Summaries({
    projects,
    today,
    language,
    reports,
}: {
    projects: ProjectName[];
    today: string;
    language: Locale;
    reports: Report[];
}) {
    const { t, project, date } = useText();
    const [open, setOpen] = useState<string | null>(null);

    return (
        <>
            <Head title={t('nav.summaries')} />
            <Title note={t('summaries.note')}>{t('nav.summaries')}</Title>
            {projects.length === 0 ? (
                <Empty title={t('today.no_projects')} />
            ) : (
                <div className="sheet mb-8 p-5">
                    <Form
                        columns
                        submit={t('summaries.make')}
                        values={{ project_id: projects[0].id, type: 'weekly', language, to: today }}
                        fields={[
                            {
                                name: 'project_id',
                                label: t('field.project'),
                                type: 'select',
                                options: projects.map((item) => ({ value: item.id, label: project(item) })),
                            },
                            {
                                name: 'type',
                                label: t('summaries.type'),
                                type: 'select',
                                options: [
                                    { value: 'weekly', label: t('summaries.weekly') },
                                    { value: 'monthly', label: t('summaries.monthly') },
                                ],
                            },
                            { name: 'to', label: t('summaries.last_day'), type: 'date' },
                            {
                                name: 'language',
                                label: t('report.language'),
                                type: 'select',
                                options: [
                                    { value: 'bn', label: t('report.bn') },
                                    { value: 'en', label: t('report.en') },
                                ],
                            },
                        ]}
                        onSend={async ({ project_id, ...values }) => {
                            const report = await api<Report>('POST', `projects/${project_id}/summary-reports`, {
                                body: { ...values, from: firstDay(values.to, values.type) },
                            });
                            setOpen(report.id);
                            await refresh('reports');
                        }}
                    />
                </div>
            )}
            {open && <Built key={open} id={open} />}
            <Section title={t('summaries.earlier')}>
                {reports.length === 0 ? (
                    <Empty title={t('summaries.none')}>
                        <Link className="link" href={to('/history')}>
                            {t('nav.history')}
                        </Link>
                    </Empty>
                ) : (
                    <ul className="sheet divide-y divide-line">
                        {reports.map((report) => (
                            <li key={report.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                <span className="min-w-0 flex-1 basis-60">
                                    <span className="block font-medium">
                                        {t(report.type === 'weekly' ? 'summaries.weekly' : 'summaries.monthly')}: {date(report.from)} –{' '}
                                        {date(report.to)}
                                    </span>
                                    <span className="block text-sm wrap-anywhere text-soft">{report.file_name}</span>
                                </span>
                                <Button
                                    look="quiet"
                                    onClick={() => {
                                        setOpen(report.id);
                                        window.scrollTo({ top: 0, behavior: 'smooth' });
                                    }}
                                >
                                    {t('report.open')}
                                    <span className="sr-only">: {report.file_name}</span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
        </>
    );
}

function Built({ id }: { id: string }) {
    const { t } = useText();
    const { report, problem, again, replace } = useBuiltReport(() => api<Report>('GET', `reports/${id}`), id);

    return (
        <Section title={t('summaries.report')}>
            {problem ? (
                <Notice tone="stop">
                    {problem}{' '}
                    <button type="button" className="link" onClick={again}>
                        {t('common.try_again')}
                    </button>
                </Notice>
            ) : report?.status === 'ready' ? (
                <ReportCard report={report} onChange={replace} canShare />
            ) : (
                <Waiting>{t('report.building')}</Waiting>
            )}
        </Section>
    );
}
