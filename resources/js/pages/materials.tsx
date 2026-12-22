import { Head } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ButtonLink, Empty, Notice, Table, Title, Waiting } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { ProjectName } from '@/types';

interface Ledger {
    from: string;
    to: string;
    logs: number;
    not_approved: number;
    materials: {
        name: string;
        unit: string | null;
        received: number | null;
        used: number | null;
        balance: number | null;
        days: number;
        last_date: string;
    }[];
}

/** What came, what was used and what should be left, from approved logs only. */
export default function Materials({ projects, project: wanted }: { projects: ProjectName[]; project: string | null }) {
    const { t, project, date, day, amount, label } = useText();
    const [id, setId] = useState(projects.find((item) => item.id === wanted)?.id ?? projects[0]?.id);
    const [from, setFrom] = useState('');
    const [until, setUntil] = useState('');
    const [ledger, setLedger] = useState<Ledger | null>(null);
    const { act, problem } = useAct();

    useEffect(() => {
        if (!id) {
            return;
        }
        const stop = new AbortController();
        const dates = new URLSearchParams({ ...(from && { from }), ...(until && { to: until }) });
        setLedger(null);
        void act('load', () => api<Ledger>('GET', `projects/${id}/materials-ledger?${dates}`, { signal: stop.signal })).then(
            (answer) => !stop.signal.aborted && answer && setLedger(answer),
            () => undefined,
        );

        return () => stop.abort();
    }, [id, from, until, act]);

    const cell = (value: number | null, unit: string | null) =>
        value === null ? <span className="text-soft">{t('log.not_mentioned')}</span> : `${amount(value)} ${label('units', unit)}`;

    return (
        <>
            <Head title={t('nav.materials')} />
            <Title note={t('materials.note')}>{t('nav.materials')}</Title>
            {projects.length === 0 ? (
                <Empty title={t('today.no_projects')} action={<ButtonLink href={to('/projects')}>{t('nav.projects')}</ButtonLink>} />
            ) : (
                <>
                    <div className="mb-6 grid gap-3 sm:grid-cols-3">
                        <label>
                            <span className="mb-1 block font-medium">{t('field.project')}</span>
                            <select className="field" value={id} onChange={(event) => setId(event.target.value)}>
                                {projects.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {project(item)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            <span className="mb-1 block font-medium">{t('field.from')}</span>
                            <input type="date" className="field" value={from} onChange={(event) => setFrom(event.target.value)} />
                        </label>
                        <label>
                            <span className="mb-1 block font-medium">{t('field.to')}</span>
                            <input type="date" className="field" value={until} onChange={(event) => setUntil(event.target.value)} />
                        </label>
                    </div>
                    {problem ? (
                        <Notice tone="stop">{problem}</Notice>
                    ) : !ledger ? (
                        <Waiting>{t('common.loading')}</Waiting>
                    ) : (
                        <>
                            <p className="mb-3 text-soft">
                                {t('materials.period', { from: date(ledger.from), to: date(ledger.to), n: ledger.logs })}
                            </p>
                            {ledger.not_approved > 0 && (
                                <Notice tone="gap" className="mb-4">
                                    {t('materials.not_approved', { n: ledger.not_approved })}
                                </Notice>
                            )}
                            <Table
                                empty={t('materials.none')}
                                head={[
                                    t('materials.name'),
                                    t('materials.received'),
                                    t('materials.used'),
                                    t('materials.balance'),
                                    t('materials.last'),
                                ]}
                                rows={ledger.materials.map((row) => [
                                    <span key="name" className="font-medium">
                                        {row.name}
                                    </span>,
                                    cell(row.received, row.unit),
                                    cell(row.used, row.unit),
                                    row.balance === null ? (
                                        <span className="text-soft">{t('materials.unknown')}</span>
                                    ) : (
                                        <strong className={row.balance < 0 ? 'text-stop' : ''}>
                                            {amount(row.balance)} {label('units', row.unit)}
                                        </strong>
                                    ),
                                    day(row.last_date),
                                ])}
                            />
                            {ledger.materials.some((row) => row.balance !== null && row.balance < 0) && (
                                <p className="mt-3 text-stop">{t('materials.negative')}</p>
                            )}
                        </>
                    )}
                </>
            )}
        </>
    );
}
