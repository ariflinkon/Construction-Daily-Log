import { Head, Link, router, usePage } from '@inertiajs/react';
import { FileText, Paperclip, Pencil } from 'lucide-react';
import { type ChangeEvent, type ReactNode, useEffect, useRef, useState } from 'react';
import { Form } from '@/components/form';
import { RecordForm } from '@/components/record-form';
import { Sure } from '@/components/rows';
import { Button, ButtonAnchor, ButtonLink, Dialog, Facts, Notice, Section, Title, Waiting } from '@/components/ui';
import { SignaturePad, StatusTag } from '@/components/works';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { type Data, isNumber, type Kind, type KindField, NEXT, query, type Rec, show, useKinds, useLoad, type Value } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    record: Rec;
    projects: ProjectName[];
}

export default function RecordPage({ record, projects }: Props) {
    const { t } = useText();
    const { data: kinds, problem } = useKinds();

    return (
        <>
            <Head title={record.title} />
            {problem ? (
                <Notice tone="stop">{problem}</Notice>
            ) : kinds ? (
                <Whole key={record.id} first={record} kinds={kinds} projects={projects} />
            ) : (
                <Waiting>{t('common.loading')}</Waiting>
            )}
        </>
    );
}

/** Everything about one record. Also used beside a drawing. */
function Whole({ first, kinds, projects }: { first: Rec; kinds: Record<string, Kind>; projects: ProjectName[] }) {
    const text = useText();
    const { t, num, time } = text;
    const { access, rights } = usePage<Shared>().props.company!;
    const [record, setRecord] = useState(first);
    const [editing, setEditing] = useState(false);
    const [refusing, setRefusing] = useState<{ value: string; label: string } | null>(null);
    const { act, busy, problem } = useAct();
    useEffect(() => setRecord(first), [first]);
    const kind = kinds[record.kind];
    const closed = ['read_only', 'suspended'].includes(access.state);
    const next = (closed ? [] : (NEXT[record.kind] ?? [])).filter(
        (name) => kinds[name] && access.parts[name] && (kinds[name].area !== 'money' || rights['money.see']),
    );
    const move = (status: string, note?: string) =>
        api<Rec>('POST', `records/${record.id}/move`, { body: { status, note: note || null, lock_version: record.lock_version } }).then(
            (answer) => {
                setRecord(answer);
                setRefusing(null);
            },
        );

    return (
        <>
            <p className="mb-2 text-sm">
                <Link className="link" href={to(`/books/${record.kind}${query({ project_id: record.project?.id })}`)}>
                    {kind.many}
                </Link>
                {record.project && (
                    <>
                        {' · '}
                        <Link className="link" href={to(`/projects/${record.project.id}`)}>
                            {record.project.name}
                        </Link>
                    </>
                )}
            </p>
            <Title
                note={
                    <span className="flex flex-wrap items-center gap-2">
                        {kind.label} {num(record.number)} {kind.statuses.length > 1 && <StatusTag record={record} />}
                    </span>
                }
                actions={
                    !editing && (
                        <>
                            {kind.pdf && (
                                <ButtonAnchor look="plain" target="_blank" rel="noreferrer" href={to(`/api/v1/records/${record.id}/pdf`)}>
                                    <FileText className="size-5" aria-hidden />
                                    PDF
                                </ButtonAnchor>
                            )}
                            {record.can.change && !closed && record.kind !== 'checkin' && (
                                <Button look="plain" onClick={() => setEditing(true)}>
                                    <Pencil className="size-5" aria-hidden />
                                    {t('common.edit')}
                                </Button>
                            )}
                        </>
                    )
                }
            >
                {record.title}
            </Title>
            {editing ? (
                <section className="sheet mb-8 p-4 sm:p-6">
                    <RecordForm
                        kind={record.kind}
                        record={record}
                        projects={projects}
                        onDone={(answer) => {
                            setRecord(answer);
                            setEditing(false);
                            window.scrollTo({ top: 0 });
                        }}
                        onCancel={() => setEditing(false)}
                    />
                </section>
            ) : (
                <>
                    {!closed && record.can.steps.length + next.length > 0 && (
                        <div className="mb-6 flex flex-wrap items-center gap-2">
                            {record.can.steps.map((step, n) => (
                                <Button
                                    key={step.value}
                                    look={n === 0 ? 'main' : 'plain'}
                                    disabled={busy !== null}
                                    onClick={() =>
                                        ['rejected', 'draft', 'refused', 'cancelled', 'answered', 'fixed'].includes(step.value)
                                            ? setRefusing(step)
                                            : void act('move', () => move(step.value))
                                    }
                                >
                                    {step.label}
                                </Button>
                            ))}
                            {next.map((name) => (
                                <ButtonLink
                                    key={name}
                                    look="quiet"
                                    href={to(`/books/${name}${query({ project_id: record.project?.id, from_id: record.id })}`)}
                                >
                                    +{' '}
                                    {name === record.kind ? t(name === 'drawing' ? 'works.new_revision' : 'works.copy') : kinds[name].label}
                                </ButtonLink>
                            ))}
                        </div>
                    )}
                    {problem && (
                        <Notice tone="stop" className="mb-5">
                            {problem}
                        </Notice>
                    )}
                    <Values kind={kind} record={record} />
                    {kind.lines.map(
                        (part) =>
                            (record.lines[part.name] ?? []).length > 0 && (
                                <Section key={part.name} title={part.label}>
                                    <LineTable fields={part.fields} lines={record.lines[part.name]} record={record} />
                                </Section>
                            ),
                    )}
                    {(kind.files || record.files.length > 0) && <Papers record={record} closed={closed} onChange={setRecord} />}
                    {kind.signature && record.can.files && !closed && !record.files.some((file) => file.name.startsWith('signature.')) && (
                        <Section title={t('works.signature')}>
                            <SignaturePad
                                onSave={async (file) => {
                                    const body = new FormData();
                                    body.append('file', file);
                                    await act('sign', () => api<Rec>('POST', `records/${record.id}/files`, { body })).then(
                                        (answer) => answer && setRecord(answer),
                                    );
                                }}
                            />
                        </Section>
                    )}
                    <Story record={record} />
                    <p className="mb-6 text-sm text-soft">
                        {t('works.written_by', { name: record.created_by?.name ?? '—', time: time(record.created_at) })}
                        {record.checked_by && ` ${t('works.checked_by', { name: record.checked_by })}`}
                        {record.decided_by &&
                            record.decided_at &&
                            ` ${t('works.decided_by', { name: record.decided_by.name, time: time(record.decided_at) })}`}
                    </p>
                    {record.can.change && !closed && (
                        <div className="flex border-t border-line pt-4">
                            <Sure
                                label={t('common.delete')}
                                question={t('works.delete_sure', { name: record.title })}
                                onYes={async () => {
                                    await api('DELETE', `records/${record.id}`, { body: { lock_version: record.lock_version } });
                                    router.visit(to(`/books/${record.kind}${query({ project_id: record.project?.id })}`), {
                                        replace: true,
                                    });
                                }}
                            />
                        </div>
                    )}
                </>
            )}
            <Dialog title={refusing?.label ?? ''} open={refusing !== null} onClose={() => setRefusing(null)}>
                {refusing && (
                    <Form
                        submit={refusing.label}
                        fields={[{ name: 'note', label: t('works.why'), type: 'textarea', max: 500, optional: true }]}
                        onSend={(values) => move(refusing.value, values.note)}
                    />
                )}
            </Dialog>
        </>
    );
}

function Linked({ field, value, record }: { field: KindField; value: Value; record: Rec }): ReactNode {
    const text = useText();
    if (['ref', 'refs'].includes(field.type) && value) {
        return ([] as string[]).concat(value as string | string[]).map((id, n) => (
            <span key={id}>
                {n > 0 && ', '}
                <Link className="link" href={to(`/records/${id}`)}>
                    {record.refs[id]?.title ?? '—'}
                </Link>
            </span>
        ));
    }

    return show(text, field.type, value, { field, refs: record.refs });
}

function Values({ kind, record }: { kind: Kind; record: Rec }) {
    const fields = kind.fields.filter((field) => !['uuid', 'list', 'share', 'coord'].includes(field.type) && field.name !== 'words');

    return (
        <div className="mb-8">
            <Facts
                rows={fields
                    .filter((field) => {
                        const value = record.data[field.name];

                        return (
                            value !== null &&
                            value !== undefined &&
                            value !== '' &&
                            value !== false &&
                            !(Array.isArray(value) && value.length === 0)
                        );
                    })
                    .map((field) => [
                        field.label,
                        <span key={field.name} className={field.type === 'area' ? 'whitespace-pre-line' : ''}>
                            {['money', 'signedmoney', 'rate'].includes(field.type) && '৳'}
                            <Linked field={field} value={record.data[field.name]} record={record} />
                        </span>,
                    ])}
            />
        </div>
    );
}

function LineTable({ fields, lines, record }: { fields: KindField[]; lines: Data[]; record: Rec }) {
    // A column that is empty everywhere says nothing.
    const shown = fields.filter(
        (field) =>
            field.type !== 'uuid' &&
            lines.some((line) => line[field.name] !== null && line[field.name] !== undefined && line[field.name] !== false),
    );

    return (
        <div className="sheet overflow-x-auto" tabIndex={0} role="group" aria-label={shown.map((field) => field.label).join(', ')}>
            <table className="w-full text-left">
                <thead>
                    <tr className="border-b border-line bg-sunk">
                        {shown.map((field) => (
                            <th
                                key={field.name}
                                scope="col"
                                className={`px-3 py-2 text-sm font-semibold ${isNumber(field.type) ? 'text-right' : ''}`}
                            >
                                {field.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-line">
                    {lines.map((line, n) => (
                        <tr key={n}>
                            {shown.map((field) => (
                                <td
                                    key={field.name}
                                    className={`px-3 py-2 align-top ${isNumber(field.type) ? 'text-right whitespace-nowrap' : ''}`}
                                >
                                    <Linked field={field} value={line[field.name]} record={record} />
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export function Papers({ record, closed, onChange }: { record: Rec; closed: boolean; onChange: (record: Rec) => void }) {
    const { t, bytes } = useText();
    const { act, busy, problem } = useAct();
    const input = useRef<HTMLInputElement>(null);
    const add = (event: ChangeEvent<HTMLInputElement>) => {
        const files = Array.from(event.target.files ?? []);
        event.target.value = '';
        void act('file', async () => {
            for (const file of files) {
                const body = new FormData();
                body.append('file', file);
                onChange(await api<Rec>('POST', `records/${record.id}/files`, { body }));
            }
        });
    };

    return (
        <Section
            title={t('works.files')}
            actions={
                record.can.files &&
                !closed && (
                    <Button look="quiet" disabled={busy !== null} onClick={() => input.current?.click()}>
                        <Paperclip className="size-5" aria-hidden />
                        {t(busy ? 'works.uploading' : 'works.add_file')}
                    </Button>
                )
            }
        >
            <input
                ref={input}
                type="file"
                multiple
                accept="image/*,application/pdf"
                className="hidden"
                onChange={add}
                aria-hidden
                tabIndex={-1}
            />
            {record.files.length === 0 ? (
                <p className="text-soft">{t('works.no_files')}</p>
            ) : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {record.files.map((file) => (
                        <li key={file.id} className="sheet overflow-hidden">
                            <a
                                href={to(`/api/v1/record-files/${file.id}`)}
                                target="_blank"
                                rel="noreferrer"
                                className="block hover:brightness-98"
                            >
                                {file.mime.startsWith('image/') ? (
                                    <img
                                        src={to(`/api/v1/record-files/${file.id}`)}
                                        alt=""
                                        loading="lazy"
                                        className="aspect-4/3 w-full bg-sunk object-cover"
                                    />
                                ) : (
                                    <span className="grid aspect-4/3 place-items-center bg-sunk">
                                        <FileText className="size-10 text-soft" aria-hidden />
                                    </span>
                                )}
                                <span className="block px-3 pt-2 text-sm wrap-anywhere">
                                    {file.name} <span className="text-soft">{bytes(file.bytes)}</span>
                                </span>
                            </a>
                            {record.can.change && !closed ? (
                                <button
                                    type="button"
                                    className="min-h-11 px-3 text-sm font-medium text-stop"
                                    disabled={busy !== null}
                                    onClick={() =>
                                        void act('drop', () => api<Rec>('DELETE', `record-files/${file.id}`)).then(
                                            (answer) => answer && onChange(answer),
                                        )
                                    }
                                >
                                    {t('common.delete')}
                                    <span className="sr-only">: {file.name}</span>
                                </button>
                            ) : (
                                <span className="block h-2" />
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {problem && (
                <Notice tone="stop" className="mt-3">
                    {problem}
                </Notice>
            )}
        </Section>
    );
}

interface Happened {
    id: string;
    action: string;
    by: string | null;
    note: string | null;
    created_at: string;
    changes: { field: string; type: string; old: Value; new: Value }[];
}

/** Who changed what, and when. Fetched only when somebody wants to know. */
function Story({ record }: { record: Rec }) {
    const [open, setOpen] = useState(false);
    const { t } = useText();

    return (
        <details className="mb-4" onToggle={(event) => setOpen(event.currentTarget.open)}>
            <summary className="link inline-flex min-h-11 cursor-pointer items-center">{t('works.history')}</summary>
            {open && <Events record={record} />}
        </details>
    );
}

function Events({ record }: { record: Rec }) {
    const text = useText();
    const { t, time, label } = text;
    const { data, problem } = useLoad(
        () => api<{ events: Happened[] }>('GET', `records/${record.id}/history`),
        [record.id, record.lock_version],
    );
    if (problem) {
        return <Notice tone="stop">{problem}</Notice>;
    }
    if (!data) {
        return <Waiting>{t('common.loading')}</Waiting>;
    }

    return (
        <ol className="sheet divide-y divide-line">
            {data.events.map((event) => (
                <li key={event.id} className="px-4 py-3">
                    <p>
                        <strong>{label('events', event.action)}</strong>{' '}
                        <span className="text-soft">{[event.by, time(event.created_at)].filter(Boolean).join(', ')}</span>
                    </p>
                    {event.note && <p className="wrap-anywhere">{event.note}</p>}
                    {event.changes.length > 0 && (
                        <ul className="mt-1 text-sm">
                            {event.changes.map((change, n) => (
                                <li key={n} className="wrap-anywhere">
                                    {change.field}: <s className="text-soft">{show(text, plain(change), change.old)}</s> →{' '}
                                    {show(text, plain(change), change.new)}
                                </li>
                            ))}
                        </ul>
                    )}
                </li>
            ))}
        </ol>
    );
}

/** The server has already put words in place of codes. A list and a link come as a count or an id, and those are not shown as such. */
const plain = (change: Happened['changes'][number]): string =>
    ['pick', 'ref', 'person', 'project', 'refs'].includes(change.type) ? 'text' : change.type;
