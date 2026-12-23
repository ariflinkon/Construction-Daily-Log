import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { ReactNode } from 'react';
import { PlanTag } from '@/components/works';
import { useText } from '@/lib/i18n';
import type { Place } from '@/lib/menu';
import { to } from '@/lib/path';
import { type Area, type FigureName, query } from '@/lib/works';

/** Large places to press, each with its picture. */
export function Tiles({ places, project }: { places: Place[]; project?: string }) {
    return (
        <ul className="grid grid-cols-4 gap-2 sm:grid-cols-6 sm:gap-3">
            {places.map((one) => (
                <li key={one.href}>
                    <Link
                        href={to(`${one.href}${one.area ? query({ project_id: project }) : ''}`)}
                        className="sheet flex h-full min-h-20 flex-col items-center gap-1.5 px-0.5 pt-3 pb-2 text-center text-[0.8125rem] leading-tight font-medium hover:bg-sunk"
                    >
                        <one.icon className="size-6 shrink-0 text-teal" aria-hidden />
                        <span className="max-w-full wrap-break-word">{one.short}</span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}

export interface Row {
    href: string;
    name: string;
    note?: string;
    icon?: Place['icon'];
    open: boolean;
    plan: string;
    /** Opens the form for a new one. */
    add?: string;
}

/** Books and reports to open. What the package does not have is shown with the package that has it. */
export function Rows({ rows }: { rows: Row[] }) {
    const { t } = useText();

    return (
        <ul className="grid gap-2 sm:grid-cols-2">
            {rows.map((row) => (
                <li key={row.href} className="sheet flex items-stretch">
                    <Link
                        href={to(row.open ? row.href : '/plan')}
                        className={`flex min-h-14 min-w-0 flex-1 items-center gap-3 rounded-xl px-4 py-2 hover:bg-sunk ${row.open ? '' : 'text-soft'}`}
                    >
                        {row.icon && <row.icon className="size-5 shrink-0 text-teal" aria-hidden />}
                        <span className="min-w-0 flex-1">
                            <span className="block font-medium wrap-anywhere">{row.name}</span>
                            {row.note && <span className="block text-sm text-soft">{row.note}</span>}
                        </span>
                        {!row.open && <PlanTag plan={row.plan} />}
                    </Link>
                    {row.open && row.add && (
                        <Link
                            href={to(row.add)}
                            aria-label={t('menu.new', { name: row.name })}
                            className="grid w-14 shrink-0 place-items-center rounded-r-xl border-l border-line text-teal hover:bg-sunk"
                        >
                            <Plus className="size-5" aria-hidden />
                        </Link>
                    )}
                </li>
            ))}
        </ul>
    );
}

export const bookRows = (area: Area, writable: boolean, project?: string): Row[] =>
    area.kinds
        .filter((kind) => !project || kind.scope !== 'company')
        .map((kind) => ({
            href: `/books/${kind.kind}${query({ project_id: project })}`,
            name: kind.many,
            open: kind.open,
            plan: kind.plan,
            add: writable && kind.write ? `/books/${kind.kind}${query({ project_id: project, new: '1' })}` : undefined,
        }));

export const reportRows = (figures: FigureName[], project?: string): Row[] =>
    figures.map((one) => ({
        href: `/figures/${one.name}${query({ project_id: project })}`,
        name: one.title,
        note: one.about,
        open: one.open,
        plan: one.plan,
    }));

export const toolRows = (places: Place[], project?: string): Row[] =>
    places.map((one) => ({
        href: `${one.href}${query({ project_id: project })}`,
        name: one.label,
        icon: one.icon,
        open: true,
        plan: '',
    }));

export function Group({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="mb-7">
            <h2 className="mb-2.5 text-lg">{title}</h2>
            {children}
        </section>
    );
}
