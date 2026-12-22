import { Link } from '@inertiajs/react';
import { LoaderCircle, X } from 'lucide-react';
import { type ButtonHTMLAttributes, type ComponentProps, type ReactNode, useEffect, useId, useRef } from 'react';
import { useText } from '@/lib/i18n';

const looks = {
    main: 'bg-teal text-on-teal hover:brightness-110',
    plain: 'border border-edge bg-sheet text-ink hover:bg-sunk',
    quiet: 'text-teal hover:bg-sunk',
    danger: 'border border-stop text-stop hover:bg-stop-wash',
};
const button = (look: keyof typeof looks, className = '') =>
    `inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 py-2 text-center leading-snug font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-55 ${looks[look]} ${className}`;

export function Button({
    look = 'main',
    className,
    type = 'button',
    ...props
}: ButtonHTMLAttributes<HTMLButtonElement> & { look?: keyof typeof looks }) {
    return <button type={type} className={button(look, className)} {...props} />;
}

export function ButtonLink({ look = 'main', className, ...props }: ComponentProps<typeof Link> & { look?: keyof typeof looks }) {
    return <Link className={button(look, className as string)} {...props} />;
}

/** For addresses the browser should open itself: files, other sites, print pages. */
export function ButtonAnchor({ look = 'main', className, ...props }: ComponentProps<'a'> & { look?: keyof typeof looks }) {
    return <a className={button(look, className)} {...props} />;
}

export function Title({ children, note, actions }: { children: ReactNode; note?: ReactNode; actions?: ReactNode }) {
    return (
        <header className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3">
            <div className="max-w-2xl min-w-0">
                <h1 className="text-2xl font-bold sm:text-3xl">{children}</h1>
                {note && <p className="mt-1 text-soft">{note}</p>}
            </div>
            {actions && <div className="no-print flex flex-wrap gap-2">{actions}</div>}
        </header>
    );
}

export function Section({
    title,
    note,
    children,
    actions,
    id,
}: {
    title: ReactNode;
    note?: ReactNode;
    children: ReactNode;
    actions?: ReactNode;
    id?: string;
}) {
    return (
        <section className="mb-8 scroll-mt-20" id={id}>
            <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="text-xl">{title}</h2>
                {actions}
            </div>
            {note && <p className="-mt-1 mb-3 max-w-2xl text-soft">{note}</p>}
            {children}
        </section>
    );
}

const tones = {
    good: 'bg-good-wash text-good',
    gap: 'bg-gap-wash text-gap',
    stop: 'bg-stop-wash text-stop',
    note: 'bg-note-wash text-ink',
    dull: 'bg-sunk text-ink',
};
export type Tone = keyof typeof tones;

export function Notice({ tone = 'note', children, className = '' }: { tone?: Tone; children: ReactNode; className?: string }) {
    return (
        <div role={tone === 'stop' ? 'alert' : 'status'} className={`rounded-xl px-4 py-3 ${tones[tone]} ${className}`}>
            {children}
        </div>
    );
}

export function Tag({ tone = 'dull', children }: { tone?: Tone; children: ReactNode }) {
    return (
        <span className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-sm leading-normal font-medium ${tones[tone]}`}>
            {children}
        </span>
    );
}

/** Says what is missing and what to do next. */
export function Empty({ title, children, action }: { title: string; children?: ReactNode; action?: ReactNode }) {
    return (
        <div className="sheet px-5 py-10 text-center">
            <p className="font-display text-lg font-semibold">{title}</p>
            {children && <p className="mx-auto mt-1 max-w-md text-soft">{children}</p>}
            {action && <div className="mt-5 flex flex-wrap justify-center gap-2">{action}</div>}
        </div>
    );
}

export function Dialog({ title, open, onClose, children }: { title: string; open: boolean; onClose: () => void; children: ReactNode }) {
    const ref = useRef<HTMLDialogElement>(null);
    const id = useId();
    const { t } = useText();
    useEffect(() => {
        if (open && !ref.current?.open) {
            ref.current?.showModal();
        } else if (!open) {
            ref.current?.close();
        }
    }, [open]);

    return (
        <dialog
            ref={ref}
            onClose={onClose}
            aria-labelledby={id}
            className="sheet m-auto w-[min(36rem,calc(100vw-2rem))] text-ink backdrop:bg-black/55"
        >
            {open && (
                <div className="p-5 sm:p-6">
                    <div className="mb-4 flex items-start justify-between gap-4">
                        <h2 id={id} className="text-xl">
                            {title}
                        </h2>
                        <button type="button" onClick={onClose} aria-label={t('common.close')} className="-m-2.5 rounded p-3 hover:bg-sunk">
                            <X className="size-5" aria-hidden />
                        </button>
                    </div>
                    {children}
                </div>
            )}
        </dialog>
    );
}

export function Facts({ rows }: { rows: [ReactNode, ReactNode][] }) {
    return (
        <dl className="sheet divide-y divide-line overflow-hidden">
            {rows
                .filter(([, value]) => value !== null && value !== undefined && value !== '')
                .map(([label, value], index) => (
                    <div key={index} className="grid gap-x-4 px-4 py-2.5 sm:grid-cols-[13rem_1fr]">
                        <dt className="text-soft">{label}</dt>
                        <dd className="min-w-0 font-medium wrap-anywhere">{value}</dd>
                    </div>
                ))}
        </dl>
    );
}

export function Table({ head, rows, empty }: { head: ReactNode[]; rows: ReactNode[][]; empty?: string }) {
    if (rows.length === 0) {
        return <p className="sheet px-4 py-6 text-center text-soft">{empty}</p>;
    }

    return (
        <div className="sheet overflow-x-auto" tabIndex={0} role="group" aria-label={head.filter(Boolean).join(', ')}>
            <table className="w-full text-left">
                <thead>
                    <tr className="border-b border-line bg-sunk">
                        {head.map((cell, index) => (
                            <th key={index} scope="col" className="px-4 py-2 font-semibold whitespace-nowrap">
                                {cell}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {rows.map((row, index) => (
                        <tr key={index}>
                            {row.map((cell, column) => (
                                <td key={column} className="px-4 py-2.5 align-top">
                                    {cell}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/** Waiting for a list or a picture. The words are read out, the bar is only for the eye. */
export function Waiting({ children }: { children: ReactNode }) {
    return (
        <p role="status" className="flex items-center justify-center gap-3 px-4 py-8 text-soft">
            <LoaderCircle className="size-5 shrink-0 animate-spin" aria-hidden />
            {children}
        </p>
    );
}

/** Of so much, so much is used. The numbers stand beside it, so the bar itself is silent. */
export function Bar({ part, tone = 'teal' }: { part: number; tone?: 'teal' | 'gap' | 'stop' }) {
    return (
        <span aria-hidden className="block h-2 overflow-hidden rounded-full bg-sunk">
            <span
                className={`block h-full rounded-full transition-[width] ${{ teal: 'bg-teal', gap: 'bg-gap', stop: 'bg-stop' }[tone]}`}
                style={{ width: `${Math.max(0, Math.min(1, part)) * 100}%` }}
            />
        </span>
    );
}
