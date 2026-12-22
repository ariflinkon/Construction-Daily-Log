import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { numberOf, Status } from '@/components/log';
import { ReportCard, useBuiltReport } from '@/components/report';
import { Button, Dialog, Notice, Section, Title, Waiting } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Locale, LogLine, Report as Built, Shared } from '@/types';

interface Props {
    log: LogLine;
    revisions: { revision: number; approved_at: string }[];
    language: Locale;
}

/** The PDF of one log: look at it, download it, send it. */
export default function Report({ log, revisions, language: usual }: Props) {
    const { t, project, date, time } = useText();
    const { company } = usePage<Shared>().props;
    const approved = log.status === 'approved';
    // An earlier approved revision can be printed again while the log is being changed.
    const [revision, setRevision] = useState<number | null>(approved ? log.revision : null);
    const [language, setLanguage] = useState<Locale>(usual);
    const { report, problem, again, replace } = useBuiltReport(
        () => api<Built>('POST', `logs/${log.id}/reports`, { body: { language, revision } }),
        `${log.id}:${log.lock_version}:${language}:${revision}`,
    );
    const [whatsapp, setWhatsapp] = useState<string | null>(null);
    const { act, busy, problem: wrong } = useAct();
    const choices: [number | null, string][] = [
        ...(approved ? [] : [[null, t('report.draft_now')] as [null, string]]),
        ...revisions.map((item): [number, string] => [
            item.revision,
            t('report.revision', { n: item.revision, time: time(item.approved_at) }),
        ]),
    ];

    async function writeMessage(link: string | null) {
        const answer = await act('whatsapp', () =>
            api<{ text: string }>(
                'GET',
                `logs/${log.id}/whatsapp-summary?lang=${language}${link ? `&link=${encodeURIComponent(link)}` : ''}`,
            ),
        );
        if (answer) {
            setWhatsapp(answer.text);
        }
    }

    return (
        <>
            <Head title={`${t('log.report')}, ${numberOf(log)}`} />
            <Title note={`${project(log.project)}, ${date(log.date)}`} actions={<Status status={log.status} />}>
                {t('report.title', { number: numberOf(log) })}
            </Title>
            <p className="mb-4">
                <Link className="link inline-flex min-h-11 items-center" href={to(`/logs/${log.id}`)}>
                    {t('report.back')}
                </Link>
            </p>
            <div className="mb-5 flex flex-wrap items-end gap-4">
                <div role="group" aria-label={t('report.language')} className="flex rounded-xl border border-edge p-1">
                    {(['bn', 'en'] as const).map((value) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={language === value}
                            onClick={() => setLanguage(value)}
                            className="min-h-11 rounded-lg px-4 font-semibold hover:bg-sunk aria-pressed:bg-teal aria-pressed:text-on-teal"
                        >
                            {t(value === 'bn' ? 'report.bn' : 'report.en')}
                        </button>
                    ))}
                </div>
                {choices.length > 1 && (
                    <label className="min-w-0 basis-64">
                        <span className="mb-1 block font-medium">{t('report.which')}</span>
                        <select
                            className="field"
                            value={revision ?? ''}
                            onChange={(event) => setRevision(event.target.value ? Number(event.target.value) : null)}
                        >
                            {choices.map(([value, label]) => (
                                <option key={value ?? 'now'} value={value ?? ''}>
                                    {label}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
            </div>
            {revision === null && (
                <Notice tone="gap" className="mb-5">
                    {t('report.is_draft')}
                </Notice>
            )}
            {problem ? (
                <Notice tone="stop">
                    <p>{problem}</p>
                    <Button look="plain" className="mt-2" onClick={again}>
                        {t('common.try_again')}
                    </Button>
                </Notice>
            ) : report?.status === 'ready' ? (
                <ReportCard
                    report={report}
                    onChange={replace}
                    canShare={company!.rights['logs.approve'] && !report.draft}
                    onMessage={report.draft ? undefined : writeMessage}
                    busy={busy !== null}
                />
            ) : (
                <Waiting>{t('report.building')}</Waiting>
            )}
            {wrong && (
                <Notice tone="stop" className="mt-4">
                    {wrong}
                </Notice>
            )}
            {approved && company!.rights['summaries.create'] && (
                <Section title={t('nav.summaries')} note={t('report.summaries_note')}>
                    <Button look="plain" onClick={() => router.visit(to('/summaries'))}>
                        {t('nav.summaries')}
                    </Button>
                </Section>
            )}
            <Dialog title={t('whatsapp.title')} open={whatsapp !== null} onClose={() => setWhatsapp(null)}>
                <label className="block">
                    <span className="mb-1 block font-medium">{t('whatsapp.text')}</span>
                    <textarea className="field" rows={12} value={whatsapp ?? ''} onChange={(event) => setWhatsapp(event.target.value)} />
                </label>
                <div className="mt-4 flex flex-wrap gap-2">
                    <a
                        className="inline-flex min-h-11 items-center rounded-xl bg-teal px-4 font-semibold text-on-teal hover:brightness-110"
                        href={`https://wa.me/?text=${encodeURIComponent(whatsapp ?? '')}`}
                        target="_blank"
                        rel="noreferrer"
                    >
                        {t('whatsapp.open')}
                    </a>
                    <Button look="plain" onClick={() => void navigator.clipboard.writeText(whatsapp ?? '').then(() => setWhatsapp(null))}>
                        {t('common.copy')}
                    </Button>
                </div>
            </Dialog>
        </>
    );
}
