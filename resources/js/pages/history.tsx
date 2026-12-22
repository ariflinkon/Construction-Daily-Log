import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Download } from 'lucide-react';
import { LogList } from '@/components/log';
import { ButtonAnchor, ButtonLink, Empty, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { LogLine, ProjectName } from '@/types';

type Filters = Partial<Record<'month' | 'project_id' | 'from' | 'to' | 'author_id' | 'status', string | null>>;

interface Props {
    filters: Filters;
    month: string;
    logs: LogLine[];
    next: string | null;
    calendar: LogLine[];
    projects: ProjectName[];
    people: { id: string; name: string }[];
}

const STATUSES = ['draft', 'processing', 'review', 'pending_approval', 'approved'];
const query = (values: Record<string, string | null | undefined>): string => {
    const text = new URLSearchParams(Object.entries(values).filter((pair): pair is [string, string] => !!pair[1])).toString();

    return text ? `?${text}` : '';
};

export default function History({ filters, month, logs, next, calendar, projects, people }: Props) {
    const { t, label, project } = useText();
    const { month: _, ...plain } = filters;
    const filtered = Object.values(plain).some(Boolean);
    const go = (values: Filters) =>
        router.get(to(`/history${query({ ...filters, ...values })}`), {}, { preserveScroll: true, preserveState: true });
    const choice = (name: keyof Filters, title: string, options: [string, string][]) => (
        <label className="min-w-0">
            <span className="mb-1 block font-medium">{title}</span>
            <select className="field" value={filters[name] ?? ''} onChange={(event) => go({ [name]: event.target.value })}>
                <option value="">{t('history.all')}</option>
                {options.map(([value, text]) => (
                    <option key={value} value={value}>
                        {text}
                    </option>
                ))}
            </select>
        </label>
    );
    const date = (name: 'from' | 'to', title: string) => (
        <label className="min-w-0">
            <span className="mb-1 block font-medium">{title}</span>
            <input type="date" className="field" value={filters[name] ?? ''} onChange={(event) => go({ [name]: event.target.value })} />
        </label>
    );

    return (
        <>
            <Head title={t('nav.history')} />
            <Title
                note={t('history.note')}
                actions={
                    <ButtonAnchor look="plain" href={to(`/history.csv${query(plain)}`)} download>
                        <Download className="size-5" aria-hidden />
                        {t('history.csv')}
                    </ButtonAnchor>
                }
            >
                {t('nav.history')}
            </Title>
            <div className="mb-8 grid grid-cols-2 gap-3 lg:grid-cols-5">
                {choice(
                    'project_id',
                    t('field.project'),
                    projects.map((item) => [item.id, project(item)]),
                )}
                {choice(
                    'status',
                    t('field.status'),
                    STATUSES.map((value) => [value, label('status', value)]),
                )}
                {choice(
                    'author_id',
                    t('field.author'),
                    people.map((item) => [item.id, item.name]),
                )}
                {date('from', t('field.from'))}
                {date('to', t('field.to'))}
            </div>
            <Calendar month={month} logs={calendar} link={(value) => to(`/history${query({ ...filters, month: value })}`)} />
            <Section title={t('history.list')}>
                {logs.length === 0 ? (
                    <Empty
                        title={t(filtered ? 'history.nothing' : 'history.none')}
                        action={
                            filtered && (
                                <ButtonLink look="plain" href={to('/history')}>
                                    {t('history.clear')}
                                </ButtonLink>
                            )
                        }
                    />
                ) : (
                    <LogList logs={logs} />
                )}
                <div className="mt-4 flex flex-wrap gap-2">
                    {new URLSearchParams(window.location.search).has('cursor') && (
                        <ButtonLink look="plain" href={to(`/history${query(filters)}`)}>
                            {t('history.first')}
                        </ButtonLink>
                    )}
                    {next && (
                        <ButtonLink look="plain" href={to(`/history${query({ ...filters, cursor: next })}`)}>
                            {t('history.older')}
                        </ButtonLink>
                    )}
                </div>
            </Section>
        </>
    );
}

const MARKS: Record<string, string> = {
    approved: 'bg-good',
    pending_approval: 'bg-gap',
    review: 'bg-gap',
    processing: 'bg-edge',
    draft: 'bg-edge',
};

/** Which days have a log. A week starts on Saturday here, as on every wall calendar in the country. */
function Calendar({ month, logs, link }: { month: string; logs: LogLine[]; link: (month: string) => string }) {
    const { t, num, month: monthName, date, label } = useText();
    const [year, number] = month.split('-').map(Number);
    const shift = (by: number): string => new Date(Date.UTC(year, number - 1 + by, 1)).toISOString().slice(0, 7);
    const days = new Date(Date.UTC(year, number, 0)).getUTCDate();
    const blank = (new Date(Date.UTC(year, number - 1, 1)).getUTCDay() + 1) % 7;
    const byDay = new Map<string, LogLine[]>();
    logs.forEach((log) => byDay.set(log.date, [...(byDay.get(log.date) ?? []), log]));
    const arrow = 'inline-flex size-11 items-center justify-center rounded-lg hover:bg-sunk';

    return (
        <section className="sheet mb-8 p-3 sm:p-4" aria-labelledby="month">
            <div className="mb-2 flex items-center justify-between">
                <Link preserveScroll className={arrow} href={link(shift(-1))} aria-label={t('history.month_before')}>
                    <ChevronLeft className="size-5" aria-hidden />
                </Link>
                <h2 id="month" className="text-lg">
                    {monthName(`${month}-01`)}
                </h2>
                <Link preserveScroll className={arrow} href={link(shift(1))} aria-label={t('history.month_after')}>
                    <ChevronRight className="size-5" aria-hidden />
                </Link>
            </div>
            <div aria-hidden className="grid grid-cols-7 text-center text-sm text-soft">
                {['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'].map((name) => (
                    <span key={name}>{label('weekdays', name)}</span>
                ))}
            </div>
            <ol className="mt-1 grid grid-cols-7 gap-1">
                {Array.from({ length: days }, (_, index) => {
                    const day = `${month}-${String(index + 1).padStart(2, '0')}`;
                    const found = byDay.get(day) ?? [];
                    const place = index === 0 ? { gridColumnStart: blank + 1 } : undefined;
                    const box = 'flex min-h-12 w-full flex-col items-center justify-center gap-1 rounded-lg';

                    return (
                        <li key={day} style={place}>
                            {found.length === 0 ? (
                                <span className={`${box} text-soft`}>{num(index + 1)}</span>
                            ) : (
                                <Link
                                    href={
                                        found.length === 1
                                            ? to(`/logs/${found[0].id}`)
                                            : to(`/history${query({ from: day, to: day, month })}`)
                                    }
                                    className={`${box} bg-sunk font-semibold hover:outline-2 hover:outline-teal`}
                                    aria-label={`${date(day)}: ${found.map((log) => `${log.project.code}, ${label('status', log.status)}`).join('; ')}`}
                                >
                                    {num(index + 1)}
                                    <span className="flex gap-0.5">
                                        {found.slice(0, 4).map((log) => (
                                            <span key={log.id} className={`size-2 rounded-full ${MARKS[log.status]}`} />
                                        ))}
                                    </span>
                                </Link>
                            )}
                        </li>
                    );
                })}
            </ol>
            <p className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                {(['approved', 'review', 'draft'] as const).map((status) => (
                    <span key={status} className="inline-flex items-center gap-1.5">
                        <span aria-hidden className={`size-2 rounded-full ${MARKS[status]}`} />
                        {t(`history.mark_${status}`)}
                    </span>
                ))}
            </p>
        </section>
    );
}
