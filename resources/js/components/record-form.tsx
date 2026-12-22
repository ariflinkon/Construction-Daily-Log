import { usePage } from '@inertiajs/react';
import { Camera, Plus, Trash2 } from 'lucide-react';
import { type ChangeEvent, type FormEvent, useCallback, useEffect, useId, useMemo, useRef, useState } from 'react';
import { Consent } from '@/components/consent';
import { Button, Dialog, Notice, Waiting } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api, ApiError } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { grouped, readNumber } from '@/lib/numbers';
import {
    type Choice,
    type Data,
    isMoney,
    isNumber,
    type Kind,
    type KindField,
    loadPeople,
    type Part,
    query,
    type Rec,
    type Refs,
    show,
    useKinds,
    type Value,
} from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

export interface Start {
    data: Data;
    lines: Record<string, Data[]>;
    refs: Refs;
}

/** Numbers are kept as they are typed, and read when the form is sent. */
const toInput = (field: KindField, value: Value): Value =>
    isNumber(field.type) && typeof value === 'number' ? grouped(value) : (value ?? (field.type === 'check' ? false : ''));

/** What nobody types: worked out by the server, or put there by another screen. */
const SILENT = ['uuid', 'share', 'coord', 'list'];

interface Choices {
    list: Record<string, Choice[]>;
    need: (kinds: string[], force?: boolean) => void;
}

/** The records a form may point to, loaded once per kind while the form is open. */
function useChoices(project: string | null): Choices {
    const [list, setList] = useState<Record<string, Choice[]>>({});
    const asked = useRef(new Set<string>());
    useEffect(() => {
        asked.current.clear();
        setList({});
    }, [project]);
    const need = useCallback(
        (kinds: string[], force = false) => {
            const key = kinds.join(',');
            if (asked.current.has(key) && !force) {
                return;
            }
            asked.current.add(key);
            void api<{ items: Choice[] }>('GET', `choices${query({ kinds: key, project_id: project })}`).then(
                ({ items }) => setList((old) => ({ ...old, [key]: items })),
                () => asked.current.delete(key),
            );
        },
        [project],
    );

    return { list, need };
}

interface InputProps {
    kind: string;
    field: KindField;
    value: Value;
    error?: string;
    refs: Refs;
    choices: Choices;
    people: { id: string; name: string }[];
    projects: ProjectName[];
    /** The words offered for a report that people make themselves. */
    words?: { value: string; label: string }[];
    compact?: boolean;
    onChange: (value: Value, choice?: Choice) => void;
    onAdd?: (kinds: string[], done: (choice: Choice) => void) => void;
}

function Input({ field, value, error, refs, choices, people, projects, words, compact, onChange, onAdd }: InputProps) {
    const id = useId();
    const { t, project, label, num } = useText();
    const kinds = field.kinds;
    const { need } = choices;
    useEffect(() => {
        if (kinds) {
            need(kinds);
        }
    }, [kinds, need]);
    const list = kinds ? (choices.list[kinds.join(',')] ?? []) : [];
    const common = { id, 'aria-invalid': !!error, 'aria-describedby': error || field.hint ? `${id}-note` : undefined, className: 'field' };
    const note = (error || field.hint) && (
        <p id={`${id}-note`} className={`mt-1 text-sm ${error ? 'font-medium text-stop' : 'text-soft'}`}>
            {error ?? field.hint}
        </p>
    );
    const text = typeof value === 'string' ? value : '';
    const chosen = Array.isArray(value) ? value : [];
    if (field.type === 'check') {
        return (
            <div>
                <label className="flex min-h-11 cursor-pointer items-center gap-3">
                    <input
                        {...common}
                        type="checkbox"
                        className="size-5 shrink-0 accent-teal"
                        checked={!!value}
                        onChange={(event) => onChange(event.target.checked)}
                    />
                    <span className="font-medium">{field.label}</span>
                </label>
                {note}
            </div>
        );
    }
    if (field.type === 'refs' || field.type === 'words') {
        const options =
            field.type === 'words' ? (words ?? []) : list.map((item) => ({ value: item.id, label: `${item.title} (${num(item.number)})` }));

        return (
            <fieldset aria-describedby={common['aria-describedby']}>
                <legend className="mb-1 font-medium">
                    {field.label}
                    {!field.required && <span className="font-normal text-soft"> ({t('common.optional')})</span>}
                </legend>
                <div className="field max-h-52 overflow-y-auto py-1">
                    {options.length === 0 && <p className="py-2 text-soft">{t('works.nothing_to_choose')}</p>}
                    {options.map((option) => (
                        <label key={option.value} className="flex min-h-10 cursor-pointer items-center gap-3">
                            <input
                                type="checkbox"
                                className="size-5 shrink-0 accent-teal"
                                checked={chosen.includes(option.value)}
                                onChange={(event) =>
                                    onChange(
                                        event.target.checked ? [...chosen, option.value] : chosen.filter((one) => one !== option.value),
                                    )
                                }
                            />
                            {option.label}
                        </label>
                    ))}
                </div>
                {note}
            </fieldset>
        );
    }
    let control;
    if (['pick', 'ref', 'person', 'project'].includes(field.type) || (words && field.type === 'text')) {
        const options =
            field.type === 'pick'
                ? (field.options ?? [])
                : words && field.type === 'text'
                  ? words
                  : field.type === 'person'
                    ? people.map((one) => ({ value: one.id, label: one.name }))
                    : field.type === 'project'
                      ? projects.map((one) => ({ value: one.id, label: `${project(one)} (${one.code})` }))
                      : list.map((one) => ({ value: one.id, label: one.title }));
        // What was chosen before may be closed by now. It stays what it was.
        const known = text === '' || options.some((option) => option.value === text);
        control = (
            <span className="flex gap-1.5">
                <select
                    {...common}
                    value={text}
                    onChange={(event) =>
                        onChange(
                            event.target.value,
                            list.find((one) => one.id === event.target.value),
                        )
                    }
                >
                    <option value="">{t(field.required ? 'common.choose' : 'works.none')}</option>
                    {!known && <option value={text}>{refs[text]?.title ?? '—'}</option>}
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
                {field.type === 'ref' && onAdd && (
                    <Button
                        look="plain"
                        className="shrink-0 px-3"
                        aria-label={`${t('works.add_new')}: ${field.label}`}
                        onClick={() =>
                            onAdd(kinds!, (choice) => {
                                need(kinds!, true);
                                onChange(choice.id, choice);
                            })
                        }
                    >
                        <Plus className="size-5" aria-hidden />
                    </Button>
                )}
            </span>
        );
    } else if (field.type === 'area') {
        control = (
            <textarea {...common} rows={field.name === 'body' ? 14 : 3} value={text} onChange={(event) => onChange(event.target.value)} />
        );
    } else if (field.type === 'unit') {
        control = <input {...common} type="text" list="works-units" value={text} onChange={(event) => onChange(event.target.value)} />;
    } else {
        control = (
            <span className="relative block">
                {isMoney(field.type) && !compact && (
                    <span aria-hidden className="absolute top-3 left-3 text-soft">
                        ৳
                    </span>
                )}
                <input
                    {...common}
                    className={`field ${isMoney(field.type) && !compact ? 'pl-8' : ''}`}
                    type={field.type === 'date' || field.type === 'month' ? field.type : 'text'}
                    inputMode={isNumber(field.type) ? 'decimal' : undefined}
                    value={text}
                    onChange={(event) => onChange(event.target.value)}
                />
            </span>
        );
    }

    return (
        <div>
            <label htmlFor={id} className={`mb-1 block font-medium ${compact ? 'text-sm' : ''}`}>
                {field.label}
                {!field.required && !compact && <span className="font-normal text-soft"> ({t('common.optional')})</span>}
                {field.type === 'percent' && ' %'}
                {field.type === 'unit' && text !== '' && label('units', text) !== text && (
                    <span className="font-normal text-soft"> ({label('units', text)})</span>
                )}
            </label>
            {control}
            {note}
        </div>
    );
}

/** An amount of a line while it is being typed. The server works it out again. */
function lineSum(line: Data): number | null {
    const [qty, rate] = [readNumber(String(line.qty ?? '')), readNumber(String(line.rate ?? ''))];

    return qty === null || rate === null || Number.isNaN(qty) || Number.isNaN(rate) ? null : Math.round(qty * rate * 100) / 100;
}

function Lines({
    part,
    lines,
    errors,
    shared,
    onChange,
}: {
    part: Part;
    lines: Data[];
    errors: Record<string, string>;
    shared: Omit<InputProps, 'field' | 'value' | 'onChange' | 'error'>;
    onChange: (lines: Data[]) => void;
}) {
    const text = useText();
    const { t, num } = text;
    const fields = part.fields.filter((field) => !field.computed && !SILENT.includes(field.type));
    const counts = part.fields.some((field) => field.name === 'amount' && field.computed) && fields.some((field) => field.name === 'rate');
    const sums = lines.map(lineSum);
    const empty = () =>
        Object.fromEntries(
            part.fields
                .filter((field) => !field.computed)
                .map((field) => [field.name, field.type === 'check' ? false : field.name === 'day' ? 'full' : '']),
        );
    const set = (n: number, name: string, value: Value, choice?: Choice) =>
        onChange(
            lines.map((line, at) => {
                if (at !== n) {
                    return line;
                }
                const next = { ...line, [name]: value };
                // The price from the list is a start. A person may write another one.
                if (choice?.rate != null) {
                    const price = fields.find((field) => field.name === (choice.kind === 'worker' ? 'wage' : 'rate'));
                    if (price && !line[price.name]) {
                        next[price.name] = grouped(choice.rate);
                    }
                }
                if (choice && choice.kind === 'boq') {
                    next.about = line.about || choice.title;
                    next.unit = line.unit || choice.unit || '';
                }

                return next;
            }),
        );

    return (
        <fieldset className="border-t border-line pt-4">
            <legend className="float-left mb-2 w-full font-display text-lg font-semibold">{part.label}</legend>
            <ul className="clear-both grid gap-3">
                {lines.map((line, n) => (
                    <li key={n} className="rounded-xl border border-line bg-paper p-3">
                        <div className="flex items-start gap-2">
                            <div className="grid min-w-0 flex-1 grid-cols-2 items-start gap-3 md:grid-cols-4 xl:grid-cols-6">
                                {fields.map((field) => (
                                    <div
                                        key={field.name}
                                        className={
                                            ['ref'].includes(field.type) || ['about', 'title', 'note'].includes(field.name)
                                                ? 'col-span-2'
                                                : ''
                                        }
                                    >
                                        <Input
                                            {...shared}
                                            compact
                                            field={field}
                                            value={line[field.name]}
                                            error={errors[`lines.${part.name}.${n}.${field.name}`]}
                                            onChange={(value, choice) => set(n, field.name, value, choice)}
                                        />
                                    </div>
                                ))}
                            </div>
                            <button
                                type="button"
                                className="-m-1 shrink-0 rounded-lg p-3 text-stop hover:bg-stop-wash"
                                aria-label={t('works.remove_line', { n: n + 1 })}
                                onClick={() => onChange(lines.filter((_, at) => at !== n))}
                            >
                                <Trash2 className="size-5" aria-hidden />
                            </button>
                        </div>
                        {counts && sums[n] !== null && (
                            <p className="mt-2 text-right text-sm">
                                {t('works.amount')}: <strong>৳{show(text, 'money', sums[n])}</strong>
                            </p>
                        )}
                        {errors[`lines.${part.name}.${n}`] && (
                            <p className="mt-1 text-sm font-medium text-stop">{errors[`lines.${part.name}.${n}`]}</p>
                        )}
                    </li>
                ))}
            </ul>
            {errors[`lines.${part.name}`] && <p className="mt-2 font-medium text-stop">{errors[`lines.${part.name}`]}</p>}
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                <Button look="plain" onClick={() => onChange([...lines, empty()])}>
                    <Plus className="size-5" aria-hidden />
                    {t('works.add_line')}
                    <span className="sr-only">: {part.label}</span>
                </Button>
                {counts && lines.length > 1 && (
                    <p>
                        {t('works.lines_total', { n: num(lines.length) })}{' '}
                        <strong>
                            ৳
                            {show(
                                text,
                                'money',
                                sums.reduce<number>((all, one) => all + (one ?? 0), 0),
                            )}
                        </strong>
                    </p>
                )}
            </div>
        </fieldset>
    );
}

interface Props {
    kind: string;
    projects: ProjectName[];
    /** The record to change. Without one a new record is made. */
    record?: Rec;
    project?: string | null;
    start?: Partial<Start>;
    /** Only what must be filled in, for adding a party or a material in the middle of another form. */
    brief?: boolean;
    onDone: (record: Rec) => void;
    onCancel?: () => void;
}

export function RecordForm(props: Props) {
    const { data: kinds, problem } = useKinds();
    if (problem) {
        return <Notice tone="stop">{problem}</Notice>;
    }
    const kind = kinds?.[props.kind];

    return kind ? <Loaded {...props} it={kind} kinds={kinds} /> : <Wait />;
}

function Wait() {
    const { t } = useText();

    return <Waiting>{t('common.loading')}</Waiting>;
}

const UNITS = ['bag', 'cft', 'kg', 'litre', 'm', 'm2', 'm3', 'pcs', 'rft', 'sft', 'ton', 'trip', 'truck'];

function Loaded({
    it,
    kinds,
    projects,
    record,
    project: first,
    start,
    brief,
    onDone,
    onCancel,
}: Props & { it: Kind; kinds: Record<string, Kind> }) {
    const text = useText();
    const { t, locale, project: nameOf, label } = text;
    const { props } = usePage<Shared>();
    const company = props.company!;
    const seesMoney = company.rights['money.see'];
    const [project, setProject] = useState<string>(
        record?.project?.id ?? first ?? (it.scope === 'project' && projects.length === 1 ? projects[0].id : ''),
    );
    const fields = useMemo(
        () =>
            it.fields.filter(
                (field) =>
                    !field.computed &&
                    !SILENT.includes(field.type) &&
                    (seesMoney || record === undefined || !isMoney(field.type)) &&
                    (!brief || field.required),
            ),
        [it, seesMoney, record, brief],
    );
    const fill = useCallback(
        (from: Partial<Start>): { data: Data; lines: Record<string, Data[]> } => ({
            data: {
                // Hidden fields travel along: the place of a pin on a drawing, for example.
                ...Object.fromEntries(Object.entries(from.data ?? {}).filter(([, value]) => value !== null)),
                ...Object.fromEntries(fields.map((field) => [field.name, toInput(field, from.data?.[field.name])])),
            },
            lines: Object.fromEntries(
                it.lines.map((part) => [
                    part.name,
                    (from.lines?.[part.name] ?? []).map((line) => ({
                        ...Object.fromEntries(
                            part.fields.filter((field) => !field.computed).map((field) => [field.name, toInput(field, line[field.name])]),
                        ),
                        ...(line.id ? { id: line.id } : {}),
                    })),
                ]),
            ),
        }),
        [fields, it],
    );
    const [form, setForm] = useState(() => fill(record ?? start ?? {}));
    const [refs, setRefs] = useState<Refs>(record?.refs ?? start?.refs ?? {});
    const [ready, setReady] = useState(record !== undefined || start?.lines !== undefined || brief);
    const [errors, setErrors] = useState<Record<string, string>>({});
    /** What was wrong with a field is over once somebody changes it. */
    const forgive = (at: string) =>
        setErrors((old) =>
            Object.keys(old).some((name) => name.startsWith(at))
                ? Object.fromEntries(Object.entries(old).filter(([name]) => name !== '' && !name.startsWith(at)))
                : old,
        );
    const [sending, setSending] = useState(false);
    const [key] = useState(() => crypto.randomUUID());
    const [adding, setAdding] = useState<{ kinds: string[]; kind: string; done: (choice: Choice) => void } | null>(null);
    const [people, setPeople] = useState<{ id: string; name: string }[]>([]);
    const [found, setFound] = useState<{ check: string[]; items: { name: string; known: boolean }[] } | null>(null);
    const paper = useRef<File | null>(null);
    const choices = useChoices(project || null);
    const mayAdd = !brief && (company.rights['party.write'] || company.rights['store.write']);

    // Everything the app knows already is filled in, and a person changes what is wrong.
    useEffect(() => {
        if (record || brief || start?.lines !== undefined || (it.scope === 'project' && project === '')) {
            return;
        }
        let gone = false;
        setReady(false);
        void api<Start>('GET', `prefill${query({ kind: it.name, project_id: project })}`).then(
            (answer) => {
                if (!gone) {
                    setForm((old) => {
                        const next = fill({
                            ...answer,
                            data: { ...answer.data, ...Object.fromEntries(Object.entries(start?.data ?? {}).filter(([, value]) => value)) },
                        });
                        // What somebody wrote before choosing the project stays.
                        const typed = Object.fromEntries(
                            Object.entries(old.data).filter(([name, value]) => value && !next.data[name] && typeof value === 'string'),
                        );

                        return { ...next, data: { ...next.data, ...typed } };
                    });
                    setRefs((old) => ({ ...old, ...answer.refs }));
                    setReady(true);
                }
            },
            () => !gone && setReady(true),
        );

        return () => {
            gone = true;
        };
    }, [record, brief, start, it, project, fill]);

    const asksPeople = it.fields.some((field) => field.type === 'person' && !field.computed);
    useEffect(() => {
        if (asksPeople) {
            void loadPeople().then(setPeople, () => undefined);
        }
    }, [asksPeople]);

    async function send(event: FormEvent) {
        event.preventDefault();
        const wrong: Record<string, string> = {};
        const read = (field: KindField, value: Value, at: string): Value => {
            let out: Value = typeof value === 'string' ? value.trim() : value;
            if (isNumber(field.type)) {
                const plain = String(out ?? '').replace('−', '-');
                const number = plain.startsWith('-') ? -(readNumber(plain.slice(1)) ?? NaN) : readNumber(plain);
                out = number;
                if (Number.isNaN(number)) {
                    wrong[at] = t('form.number');
                }
            } else if (field.type === 'unit' && typeof out === 'string') {
                out = UNITS.find((unit) => unit === out || label('units', unit) === out) ?? out;
            }
            if (out === '' || out === undefined) {
                out = null;
            }
            if (field.required && (out === null || (Array.isArray(out) && out.length === 0))) {
                wrong[at] ??= t('form.required');
            }

            return out;
        };
        const data: Data = {
            ...Object.fromEntries(
                it.fields
                    .filter((field) => SILENT.includes(field.type) && !field.computed && form.data[field.name] !== undefined)
                    .map((field) => [field.name, form.data[field.name]]),
            ),
            ...Object.fromEntries(fields.map((field) => [field.name, read(field, form.data[field.name], `data.${field.name}`)])),
        };
        const lines = Object.fromEntries(
            it.lines.map((part) => [
                part.name,
                form.lines[part.name].map((line, n) => ({
                    ...Object.fromEntries(
                        part.fields
                            .filter((field) => !field.computed && (seesMoney || record === undefined || !isMoney(field.type)))
                            .map((field) => [field.name, read(field, line[field.name], `lines.${part.name}.${n}.${field.name}`)]),
                    ),
                    ...(line.id ? { id: line.id } : {}),
                })),
            ]),
        );
        if (it.scope === 'project' && project === '') {
            wrong.project_id = t('form.required');
        }
        setErrors(wrong);
        if (Object.keys(wrong).length > 0) {
            return;
        }
        setSending(true);
        try {
            const body = { data, lines };
            let saved = record
                ? await api<Rec>('PATCH', `records/${record.id}`, { body: { ...body, lock_version: record.lock_version } })
                : await api<Rec>('POST', 'records', { key, body: { kind: it.name, project_id: project || null, ...body } });
            // The photo of the receipt belongs to the voucher.
            if (paper.current && saved.can.files) {
                const file = new FormData();
                file.append('file', paper.current);
                saved = await api<Rec>('POST', `records/${saved.id}/files`, { body: file }).catch(() => saved);
            }
            onDone(saved);
        } catch (error) {
            if (!(error instanceof ApiError)) {
                throw error;
            }
            const named = Object.fromEntries(Object.entries(error.fields).map(([name, messages]) => [name, messages[0]]));
            setErrors(Object.keys(named).length > 0 ? named : { '': error.text(locale) });
            setSending(false);
        }
    }

    const shared = { kind: it.name, refs, choices, people, projects };
    const onAdd = mayAdd
        ? (wanted: string[], done: (choice: Choice) => void) => {
              const may = wanted.filter((name) => ['party', 'account', 'item', 'worker', 'phase', 'equipment'].includes(name));
              if (may.length > 0) {
                  setAdding({ kinds: may, kind: may[0], done });
              }
          }
        : undefined;
    const quick = (field: KindField) =>
        field.kinds?.some((name) => ['party', 'account', 'item', 'worker', 'phase', 'equipment'].includes(name)) ? onAdd : undefined;
    // A report that people make themselves is about the fields of another kind.
    const words = (field: KindField) => {
        if (it.name !== 'saved_report') {
            return undefined;
        }
        const source = kinds[String(form.data.source ?? '')];
        if (field.name === 'source') {
            return Object.values(kinds).map((one) => ({ value: one.name, label: one.many }));
        }
        const known = (source?.fields ?? []).filter((one) => !['uuid', 'list', 'share', 'coord'].includes(one.type));

        return ['columns', 'group'].includes(field.name)
            ? [
                  { value: 'number', label: t('works.number') },
                  { value: 'project', label: t('field.project') },
                  { value: 'status', label: t('field.status') },
                  ...known.map((one) => ({ value: one.name, label: one.label })),
              ]
            : field.name === 'status'
              ? source?.statuses
              : undefined;
    };
    const known = new Set([
        ...fields.map((field) => `data.${field.name}`),
        ...it.lines.flatMap((part) => [
            `lines.${part.name}`,
            ...form.lines[part.name].flatMap((_, n) => [
                `lines.${part.name}.${n}`,
                ...part.fields.map((field) => `lines.${part.name}.${n}.${field.name}`),
            ]),
        ]),
        'project_id',
    ]);
    const loose = Object.entries(errors).filter(([name]) => !known.has(name));

    return (
        <>
            <form onSubmit={(event) => void send(event)} className="grid gap-4" noValidate>
                <datalist id="works-units">
                    {UNITS.map((unit) => (
                        <option key={unit} value={label('units', unit)} />
                    ))}
                </datalist>
                {!record && !brief && ['expense', 'grn'].includes(it.name) && (
                    <PaperReader
                        kind={it.name}
                        onRead={(answer, file) => {
                            paper.current = file;
                            setRefs((old) => ({ ...old, ...answer.refs }));
                            setForm((old) => {
                                const read = fill({ data: { ...old.data, ...answer.data }, lines: answer.lines });

                                return {
                                    data: { ...old.data, ...read.data },
                                    lines: Object.fromEntries(
                                        Object.entries(old.lines).map(([part, lines]) => [
                                            part,
                                            read.lines[part].length > 0 ? read.lines[part] : lines,
                                        ]),
                                    ),
                                };
                            });
                            setFound({ check: answer.check, items: answer.seen.items });
                        }}
                    />
                )}
                {found && (
                    <Notice tone={found.check.length > 0 ? 'gap' : 'good'}>
                        <p className="font-medium">{t(found.check.length > 0 ? 'paper.check' : 'paper.read')}</p>
                        {found.check.length > 0 && <p>{found.check.map((one) => label('paper.check', one)).join(' ')}</p>}
                        {found.items.some((item) => !item.known) && it.name === 'grn' && (
                            <p>
                                {t('paper.unknown', {
                                    names: found.items
                                        .filter((item) => !item.known)
                                        .map((item) => item.name)
                                        .join(', '),
                                })}
                            </p>
                        )}
                    </Notice>
                )}
                <div className="grid items-start gap-4 sm:grid-cols-2">
                    {it.scope !== 'company' && !record && (
                        <label className={brief ? 'hidden' : 'sm:col-span-2'}>
                            <span className="mb-1 block font-medium">
                                {t('field.project')}
                                {it.scope === 'either' && <span className="font-normal text-soft"> ({t('common.optional')})</span>}
                            </span>
                            <select
                                className="field"
                                value={project}
                                aria-invalid={!!errors.project_id}
                                onChange={(event) => setProject(event.target.value)}
                            >
                                <option value="">{t(it.scope === 'either' ? 'works.whole_company' : 'common.choose')}</option>
                                {projects.map((one) => (
                                    <option key={one.id} value={one.id}>
                                        {nameOf(one)} ({one.code})
                                    </option>
                                ))}
                            </select>
                            {errors.project_id && <span className="mt-1 block text-sm font-medium text-stop">{errors.project_id}</span>}
                        </label>
                    )}
                    {fields.map((field) => (
                        <div key={field.name} className={['area', 'refs', 'words'].includes(field.type) ? 'sm:col-span-2' : ''}>
                            <Input
                                {...shared}
                                field={field}
                                words={words(field)}
                                value={form.data[field.name]}
                                error={errors[`data.${field.name}`]}
                                onAdd={quick(field)}
                                onChange={(value) => {
                                    forgive(`data.${field.name}`);
                                    setForm((old) => ({ ...old, data: { ...old.data, [field.name]: value } }));
                                }}
                            />
                        </div>
                    ))}
                </div>
                {!ready && !(it.scope === 'project' && project === '') && <Wait />}
                {ready &&
                    !brief &&
                    it.lines.map((part) => (
                        <Lines
                            key={part.name}
                            part={part}
                            lines={form.lines[part.name]}
                            errors={errors}
                            shared={{
                                ...shared,
                                onAdd: part.fields.some((field) => quick(field)) ? onAdd : undefined,
                            }}
                            onChange={(lines) => {
                                forgive(`lines.${part.name}`);
                                setForm((old) => ({ ...old, lines: { ...old.lines, [part.name]: lines } }));
                            }}
                        />
                    ))}
                {loose.map(([name, message]) => (
                    <p key={name} role="alert" className="font-medium text-stop">
                        {message}
                    </p>
                ))}
                {Object.keys(errors).length > loose.length && (
                    <p role="alert" className="font-medium text-stop">
                        {t('works.look_above')}
                    </p>
                )}
                <div className="flex flex-wrap items-center gap-2">
                    <Button type="submit" disabled={sending}>
                        {t(sending ? 'common.saving' : 'common.save')}
                    </Button>
                    {onCancel && (
                        <Button look="plain" onClick={onCancel}>
                            {t('common.cancel')}
                        </Button>
                    )}
                </div>
            </form>
            <Dialog
                title={adding ? `${t('works.add_new')}: ${kinds[adding.kind].label}` : ''}
                open={adding !== null}
                onClose={() => setAdding(null)}
            >
                {adding && (
                    <div className="grid gap-4">
                        {adding.kinds.length > 1 && (
                            <div className="flex flex-wrap gap-2">
                                {adding.kinds.map((name) => (
                                    <Button
                                        key={name}
                                        look={name === adding.kind ? 'main' : 'plain'}
                                        onClick={() => setAdding({ ...adding, kind: name })}
                                    >
                                        {kinds[name].label}
                                    </Button>
                                ))}
                            </div>
                        )}
                        <RecordForm
                            key={adding.kind}
                            brief
                            kind={adding.kind}
                            projects={projects}
                            project={kinds[adding.kind].scope === 'project' ? project || null : null}
                            onDone={(made) => {
                                adding.done({
                                    id: made.id,
                                    kind: made.kind,
                                    title: made.title,
                                    number: made.number,
                                    unit: (made.data.unit as string) ?? null,
                                    rate: (made.data.rate as number) ?? (made.data.wage as number) ?? null,
                                    type: null,
                                    status: made.status,
                                });
                                setRefs((old) => ({ ...old, [made.id]: { title: made.title, kind: made.kind } }));
                                setAdding(null);
                            }}
                        />
                    </div>
                )}
            </Dialog>
        </>
    );
}

interface PaperAnswer extends Start {
    check: string[];
    seen: {
        supplier: string | null;
        number: string | null;
        items: { name: string; qty: number | null; unit: string | null; known: boolean }[];
    };
}

/** Takes a photo of a receipt or a delivery note and fills in what it says. */
function PaperReader({ kind, onRead }: { kind: string; onRead: (answer: PaperAnswer, file: File) => void }) {
    const { t } = useText();
    const { me, company } = usePage<Shared>().props;
    const { act, busy, problem } = useAct();
    const [consent, setConsent] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    if (company!.access.ai !== 'full' || !company!.access.parts.papers_ai) {
        return null;
    }
    const choose = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (file) {
            const body = new FormData();
            body.append('kind', kind);
            body.append('file', file);
            void act('read', () => api<PaperAnswer>('POST', 'papers/read', { body })).then((answer) => answer && onRead(answer, file));
        }
    };

    return (
        <div className="rounded-xl bg-note-wash p-4">
            <Button look="plain" disabled={busy !== null} onClick={() => (me!.consented ? input.current?.click() : setConsent(true))}>
                <Camera className="size-5" aria-hidden />
                {t(busy ? 'paper.reading' : kind === 'grn' ? 'paper.challan' : 'paper.receipt')}
            </Button>
            <p className="mt-2 text-sm text-soft">{t('paper.note')}</p>
            <input
                ref={input}
                type="file"
                accept="image/*"
                capture="environment"
                className="hidden"
                onChange={choose}
                aria-hidden
                tabIndex={-1}
            />
            {problem && <p className="mt-2 font-medium text-stop">{problem}</p>}
            <Consent
                open={consent}
                onClose={() => setConsent(false)}
                onAgree={() => {
                    setConsent(false);
                    input.current?.click();
                }}
            />
        </div>
    );
}
