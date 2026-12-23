import { Head, router, usePage } from '@inertiajs/react';
import { FileUp } from 'lucide-react';
import { type ChangeEvent, useMemo, useRef, useState } from 'react';
import { Button, ButtonLink, Notice, Title } from '@/components/ui';
import { PlanTag, ProjectSelect } from '@/components/works';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { type Column, COLUMNS, boqRows, type Read, type Which } from '@/lib/boq';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { query, show } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

/** A BOQ out of Excel. The app guesses the columns, and a person sees every line before anything is kept. */
export default function BoqImport({ projects, project: asked }: { projects: ProjectName[]; project: string | null }) {
    const text = useText();
    const { t, num } = text;
    const { access, rights } = usePage<Shared>().props.company!;
    const [project, setProject] = useState(asked ?? (projects.length === 1 ? projects[0].id : ''));
    const [read, setRead] = useState<Read | null>(null);
    const [which, setWhich] = useState<Which | null>(null);
    const [sent, setSent] = useState(0);
    const { act, busy, problem } = useAct();
    const input = useRef<HTMLInputElement>(null);
    const found = useMemo(() => (read && which ? boqRows(read, which) : null), [read, which]);
    const total = found?.rows.reduce((sum, row) => sum + row.qty * (row.rate ?? 0), 0) ?? 0;
    const open = access.parts.boq && rights['plan.write'] && !['read_only', 'suspended'].includes(access.state);
    const choose = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (file) {
            const body = new FormData();
            body.append('file', file);
            void act('read', () => api<Read>('POST', 'boq/read', { body })).then((answer) => {
                if (answer) {
                    setRead(answer);
                    setWhich(answer.columns);
                }
            });
        }
    };
    const keep = () =>
        act('keep', async () => {
            // In pieces, so that a long BOQ does not run into the time limit of the host.
            const rows = found!.rows;
            for (let at = sent; at < rows.length; at += 200) {
                await api('POST', `projects/${project}/boq`, { body: { rows: rows.slice(at, at + 200) } });
                setSent(at + 200);
            }
            router.visit(to(`/books/boq${query({ project_id: project })}`));
        });
    const widest = Math.max(0, ...(read?.rows.map((row) => row.length) ?? []));
    const title = (column: number) => {
        const head = read?.head != null ? read.rows[read.head][column] : null;

        return `${String.fromCharCode(65 + column)}${head ? `: ${String(head).slice(0, 40)}` : ''}`;
    };

    return (
        <>
            <Head title={t('boq.title')} />
            <Title note={t('boq.note')}>{t('boq.title')}</Title>
            {!open ? (
                <Notice>
                    {t(access.parts.boq ? 'works.no_right' : 'works.not_in_plan')} {!access.parts.boq && <PlanTag plan="business" />}{' '}
                    {!access.parts.boq && (
                        <ButtonLink look="quiet" href={to('/plan')}>
                            {t('access.see_plan')}
                        </ButtonLink>
                    )}
                </Notice>
            ) : (
                <div className="grid grid-cols-1 gap-6">
                    <div className="sheet grid gap-4 p-5 sm:grid-cols-2">
                        <ProjectSelect projects={projects} value={project} onChange={setProject} />
                        <div className="self-end">
                            <Button look={read ? 'plain' : 'main'} disabled={busy !== null} onClick={() => input.current?.click()}>
                                <FileUp className="size-5" aria-hidden />
                                {t(busy === 'read' ? 'boq.reading' : read ? 'boq.other_file' : 'boq.choose')}
                            </Button>
                            <input
                                ref={input}
                                type="file"
                                accept=".xlsx,.csv"
                                aria-label={t('boq.choose')}
                                tabIndex={-1}
                                className="hidden"
                                onChange={choose}
                            />
                        </div>
                    </div>
                    {read && which && found && (
                        <>
                            <fieldset className="sheet min-w-0 p-5">
                                <legend className="float-left mb-3 w-full font-display text-lg font-semibold">{t('boq.columns')}</legend>
                                <div className="clear-both grid grid-cols-2 gap-4 md:grid-cols-3">
                                    {COLUMNS.map((name: Column) => (
                                        <label key={name}>
                                            <span className="mb-1 block font-medium">{t(`boq.${name}`)}</span>
                                            <select
                                                className="field"
                                                value={which[name] ?? ''}
                                                onChange={(event) =>
                                                    setWhich({
                                                        ...which,
                                                        [name]: event.target.value === '' ? null : Number(event.target.value),
                                                    })
                                                }
                                            >
                                                <option value="">{t('works.none')}</option>
                                                {Array.from({ length: widest }, (_, column) => (
                                                    <option key={column} value={column}>
                                                        {title(column)}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                            <section>
                                <h2 className="mb-2 text-lg">{t('boq.found', { n: found.rows.length })}</h2>
                                {found.left > 0 && <p className="mb-2 text-soft">{t('boq.left', { n: found.left })}</p>}
                                {found.rows.length > 0 && (
                                    <div
                                        className="sheet max-h-[28rem] overflow-auto"
                                        tabIndex={0}
                                        role="group"
                                        aria-label={t('boq.title')}
                                    >
                                        <table className="w-full text-left text-sm">
                                            <thead className="sticky top-0 bg-sunk">
                                                <tr>
                                                    {COLUMNS.map((name) => (
                                                        <th
                                                            key={name}
                                                            scope="col"
                                                            className={`px-3 py-2 ${['qty', 'rate'].includes(name) ? 'text-right' : ''}`}
                                                        >
                                                            {t(`boq.${name}`)}
                                                        </th>
                                                    ))}
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y divide-line">
                                                {found.rows.slice(0, 300).map((row, n) => (
                                                    <tr key={n}>
                                                        <td className="px-3 py-2">{row.item_no}</td>
                                                        <td className="px-3 py-2">{row.group}</td>
                                                        <td className="min-w-64 px-3 py-2">{row.about}</td>
                                                        <td className="px-3 py-2">{row.unit}</td>
                                                        <td className="px-3 py-2 text-right">{show(text, 'qty', row.qty)}</td>
                                                        <td className="px-3 py-2 text-right">{show(text, 'rate', row.rate)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                {total > 0 && (
                                    <p className="mt-3 text-right">
                                        {t('works.total')}: <strong>৳{show(text, 'money', Math.round(total * 100) / 100)}</strong>
                                    </p>
                                )}
                            </section>
                            <div className="flex flex-wrap items-center gap-3">
                                <Button disabled={busy !== null || project === '' || found.rows.length === 0} onClick={() => void keep()}>
                                    {busy === 'keep'
                                        ? t('boq.saving', { n: num(Math.min(sent, found.rows.length)) })
                                        : t('boq.save', { n: found.rows.length })}
                                </Button>
                                {project === '' && <p className="text-soft">{t('boq.need_project')}</p>}
                            </div>
                        </>
                    )}
                    {problem && <Notice tone="stop">{problem}</Notice>}
                </div>
            )}
        </>
    );
}
