import { Link } from '@inertiajs/react';
import { Tag, type Tone } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { LogLine, LogStatus } from '@/types';

const TONES: Record<LogStatus, Tone> = { draft: 'dull', processing: 'note', review: 'gap', pending_approval: 'gap', approved: 'good' };

export function Status({ status }: { status: LogStatus }) {
    const { label } = useText();

    return <Tag tone={TONES[status]}>{label('status', status)}</Tag>;
}

/** GHB-004 */
export const numberOf = (log: Pick<LogLine, 'project' | 'number'>): string => `${log.project.code}-${String(log.number).padStart(3, '0')}`;

/** One log in any list. */
export function LogRow({ log, showDate = true }: { log: LogLine; showDate?: boolean }) {
    const { t, day, project, label, locale } = useText();
    const summary = locale === 'en' ? (log.summary_en ?? log.summary_bn) : (log.summary_bn ?? log.summary_en);

    return (
        <li>
            <Link href={to(`/logs/${log.id}`)} className="flex min-h-14 flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 hover:bg-sunk">
                <span className="min-w-0 flex-1 basis-56">
                    <span className="block font-medium wrap-anywhere">
                        {showDate && `${day(log.date)}, `}
                        {project(log.project)}
                    </span>
                    <span className="line-clamp-1 text-sm text-soft">
                        {numberOf(log)}
                        {log.shift !== 'full_day' && `, ${label('shifts', log.shift)}`}
                        {log.log_type === 'no_work'
                            ? `, ${t('log.no_work')}: ${label('no_work_reasons', log.no_work_reason)}`
                            : summary && `, ${summary}`}
                    </span>
                </span>
                <Status status={log.status} />
            </Link>
        </li>
    );
}

export function LogList({ logs, showDate }: { logs: LogLine[]; showDate?: boolean }) {
    return (
        <ul className="sheet divide-y divide-line overflow-hidden">
            {logs.map((log) => (
                <LogRow key={log.id} log={log} showDate={showDate} />
            ))}
        </ul>
    );
}
