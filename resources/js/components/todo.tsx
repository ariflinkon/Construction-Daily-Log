import { Link, usePage } from '@inertiajs/react';
import { Section, Tag } from '@/components/ui';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { type Figure, useLoad } from '@/lib/works';
import type { Shared } from '@/types';

/** What waits for this person today. Without a network it simply stays away. */
export function Todo() {
    const { t, day, num } = useText();
    const { parts } = usePage<Shared>().props.company!.access;
    const { data } = useLoad(() => (parts.dashboard ? api<Figure>('GET', 'figures/todo') : Promise.resolve(null)), [parts.dashboard]);
    const rows = data?.tables[0]?.rows ?? [];
    if (rows.length === 0) {
        return null;
    }

    return (
        <Section
            title={t('todo.title', { n: num(rows.length) })}
            actions={
                rows.length > 6 && (
                    <Link className="link" href={to('/figures/todo')}>
                        {t('todo.all')}
                    </Link>
                )
            }
        >
            <ul className="sheet divide-y divide-line overflow-hidden">
                {rows.slice(0, 6).map((row, n) => (
                    <li key={n}>
                        <Link
                            href={row.href.startsWith(to('/')) ? row.href : to(row.href)}
                            className="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-2.5 hover:bg-sunk"
                        >
                            <Tag tone={row.tone === 'bad' ? 'stop' : 'note'}>{row.what}</Tag>
                            <span className="min-w-0 flex-1 basis-48 wrap-anywhere">{row.about}</span>
                            <span className="text-sm text-soft">
                                {[row.project, row.date && day(row.date)].filter(Boolean).join(' · ')}
                            </span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Section>
    );
}
