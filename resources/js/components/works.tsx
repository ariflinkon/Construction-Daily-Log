import { Link } from '@inertiajs/react';
import { Lock } from 'lucide-react';
import { type PointerEvent, type ReactNode, useEffect, useRef, useState } from 'react';
import { Button, Tag, type Tone } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { type Area, type FigureName, query, type RecordLine, show } from '@/lib/works';
import type { ProjectName } from '@/types';

const TONES: Record<string, Tone> = {
    approved: 'good',
    paid: 'good',
    cleared: 'good',
    certified: 'good',
    reached: 'good',
    closed: 'good',
    fixed: 'good',
    answered: 'good',
    won: 'good',
    granted: 'good',
    chosen: 'good',
    handed_over: 'good',
    applied: 'good',
    submitted: 'gap',
    waiting: 'gap',
    sent: 'gap',
    doing: 'gap',
    rejected: 'stop',
    bounced: 'stop',
    refused: 'stop',
    lost: 'stop',
};

/** Kinds without steps have one status, which says nothing. */
export function StatusTag({ record }: { record: Pick<RecordLine, 'status' | 'status_label'> }) {
    return <Tag tone={TONES[record.status] ?? 'dull'}>{record.status_label}</Tag>;
}

export function PlanTag({ plan }: { plan: string }) {
    const { t } = useText();

    return (
        <Tag>
            <Lock className="size-3.5" aria-hidden />
            <span className="sr-only">{t('works.needs_plan')} </span>
            {plan[0].toUpperCase() + plan.slice(1)}
        </Tag>
    );
}

/** Every book and report of the company in groups. What the package does not have is shown with the package that has it. */
export function Shelves({ areas, figures, project }: { areas: Area[]; figures: FigureName[]; project?: string }) {
    const { t, num } = useText();
    const entry = (href: string, name: string, open: boolean, plan: string, report = false) => (
        <li key={href}>
            <Link
                href={to(open ? href : '/plan')}
                className={`flex min-h-11 items-center justify-between gap-2 rounded-lg px-3 py-1.5 hover:bg-sunk ${open ? '' : 'text-soft'}`}
            >
                <span>
                    {name}
                    {report && <span className="text-sm text-soft"> · {t('works.report')}</span>}
                </span>
                {!open && <PlanTag plan={plan} />}
            </Link>
        </li>
    );

    return (
        <div className="grid items-start gap-3 md:grid-cols-2">
            {areas.map((area) => {
                const kinds = project ? area.kinds.filter((kind) => kind.scope !== 'company') : area.kinds;
                const reports = figures.filter((figure) => figure.group === area.area);

                return kinds.length + reports.length === 0 ? null : (
                    <details key={area.area} className="sheet group">
                        <summary className="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 px-4 font-display text-lg font-semibold [&::-webkit-details-marker]:hidden">
                            {area.label}
                            <span className="text-sm font-normal text-soft">{num(kinds.length + reports.length)}</span>
                        </summary>
                        <ul className="border-t border-line p-2">
                            {kinds.map((kind) =>
                                entry(`/books/${kind.kind}${query({ project_id: project })}`, kind.many, kind.open, kind.plan),
                            )}
                            {area.area === 'contract' &&
                                kinds.some((kind) => kind.kind === 'boq') &&
                                entry(
                                    `/boq/import${query({ project_id: project })}`,
                                    t('boq.title'),
                                    kinds.find((kind) => kind.kind === 'boq')!.open,
                                    'business',
                                )}
                            {reports.map((figure) =>
                                entry(
                                    `/figures/${figure.name}${query({ project_id: project })}`,
                                    figure.title,
                                    figure.open,
                                    figure.plan,
                                    true,
                                ),
                            )}
                        </ul>
                    </details>
                );
            })}
        </div>
    );
}

export function ProjectSelect({
    projects,
    value,
    all,
    onChange,
}: {
    projects: ProjectName[];
    value: string;
    /** What the empty choice means. Without it one project must be chosen. */
    all?: string;
    onChange: (id: string) => void;
}) {
    const { t, project } = useText();

    return (
        <label className="block min-w-0">
            <span className="mb-1 block font-medium">{t('field.project')}</span>
            <select className="field" value={value} onChange={(event) => onChange(event.target.value)}>
                {(all || value === '') && <option value="">{all ?? t('common.choose')}</option>}
                {projects.map((one) => (
                    <option key={one.id} value={one.id}>
                        {project(one)} ({one.code})
                    </option>
                ))}
            </select>
        </label>
    );
}

/** One record in a list. */
export function RecordRow({ record, steps = true, extra }: { record: RecordLine; steps?: boolean; extra?: ReactNode }) {
    const text = useText();
    const { num, day } = text;
    // These books have their own page.
    const href = record.kind === 'drawing' ? `/drawings/${record.id}` : `/records/${record.id}`;

    return (
        <li>
            <Link href={to(href)} className="flex min-h-14 flex-wrap items-center gap-x-4 gap-y-1 px-4 py-2.5 hover:bg-sunk">
                <span className="min-w-0 flex-1 basis-56">
                    <span className="block font-medium wrap-anywhere">{record.title}</span>
                    <span className="block text-sm text-soft">
                        {[num(record.number), record.project?.code, record.date && day(record.date), extra]
                            .filter(Boolean)
                            .map((one, n) => (
                                <span key={n}>
                                    {n > 0 && ' · '}
                                    {one}
                                </span>
                            ))}
                    </span>
                </span>
                {record.amount !== null && <strong className="whitespace-nowrap">৳{show(text, 'money', record.amount)}</strong>}
                {steps && <StatusTag record={record} />}
            </Link>
        </li>
    );
}

/** A person signs with a finger. */
export function SignaturePad({ onSave }: { onSave: (file: File) => Promise<unknown> }) {
    const { t } = useText();
    const ref = useRef<HTMLCanvasElement>(null);
    const [drawn, setDrawn] = useState(false);
    const [busy, setBusy] = useState(false);
    const clear = () => {
        const canvas = ref.current!;
        const pen = canvas.getContext('2d')!;
        pen.fillStyle = '#ffffff';
        pen.fillRect(0, 0, canvas.width, canvas.height);
        setDrawn(false);
    };
    useEffect(clear, []);
    const spot = (event: PointerEvent<HTMLCanvasElement>) => {
        const box = event.currentTarget.getBoundingClientRect();

        return [
            ((event.clientX - box.left) / box.width) * event.currentTarget.width,
            ((event.clientY - box.top) / box.height) * event.currentTarget.height,
        ] as const;
    };

    return (
        <div>
            <p className="mb-2">{t('works.sign_here')}</p>
            <canvas
                ref={ref}
                width={900}
                height={300}
                aria-label={t('works.sign_here')}
                className="w-full touch-none rounded-xl border border-edge bg-white"
                onPointerDown={(event) => {
                    event.currentTarget.setPointerCapture(event.pointerId);
                    const pen = event.currentTarget.getContext('2d')!;
                    pen.strokeStyle = '#0b0d0c';
                    pen.lineWidth = 5;
                    pen.lineCap = pen.lineJoin = 'round';
                    pen.beginPath();
                    pen.moveTo(...spot(event));
                }}
                onPointerMove={(event) => {
                    if (event.buttons > 0) {
                        const pen = event.currentTarget.getContext('2d')!;
                        pen.lineTo(...spot(event));
                        pen.stroke();
                        setDrawn(true);
                    }
                }}
            />
            <div className="mt-3 flex gap-2">
                <Button
                    disabled={!drawn || busy}
                    onClick={() =>
                        ref.current!.toBlob((blob) => {
                            if (blob) {
                                setBusy(true);
                                void onSave(new File([blob], 'signature.png', { type: 'image/png' })).finally(() => setBusy(false));
                            }
                        }, 'image/png')
                    }
                >
                    {t('works.sign_save')}
                </Button>
                <Button look="plain" onClick={clear}>
                    {t('works.sign_again')}
                </Button>
            </div>
        </div>
    );
}
