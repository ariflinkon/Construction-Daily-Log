import { useEffect, useState } from 'react';
import { api, ApiError } from '@/lib/api';
import { type Texts, useText } from '@/lib/i18n';
import type { Locale, Member } from '@/types';

export type Value = string | number | boolean | string[] | null | undefined;
export type Data = Record<string, Value>;

export interface KindField {
    name: string;
    type: string;
    label: string;
    required: boolean;
    /** Worked out by the server and never typed. */
    computed: boolean;
    options: { value: string; label: string }[] | null;
    kinds: string[] | null;
    hint: string | null;
}

export interface Part {
    name: string;
    label: string;
    fields: KindField[];
}

/** What a kind of record holds. The server says it, so a new field needs no change here. */
export interface Kind {
    name: string;
    label: string;
    many: string;
    note: string | null;
    area: string;
    plan: string;
    scope: 'project' | 'either' | 'company';
    fields: KindField[];
    lines: Part[];
    files: boolean;
    pdf: boolean;
    signature: boolean;
    date: string | null;
    due: string | null;
    statuses: { value: string; label: string }[];
}

export type Refs = Record<string, { title: string; kind: string }>;

export interface RecordLine {
    id: string;
    kind: string;
    number: string;
    title: string;
    status: string;
    status_label: string;
    project: { id: string; code: string; name: string } | null;
    date: string | null;
    due: string | null;
    amount: number | null;
    data: Data;
    refs: Refs;
    lock_version: number;
    created_by: { id: string; name: string } | null;
    created_at: string;
    updated_at: string;
}

export interface Rec extends RecordLine {
    lines: Record<string, (Data & { id: string })[]>;
    files: { id: string; name: string; mime: string; bytes: number; created_at: string }[];
    decided_by: { id: string; name: string } | null;
    decided_at: string | null;
    checked_by: string | null;
    can: { change: boolean; files: boolean; steps: { value: string; label: string; decides: boolean }[] };
}

export interface Choice {
    id: string;
    kind: string;
    title: string;
    number: string;
    unit: string | null;
    rate: number | null;
    type: string | null;
    status: string;
}

export type FigureTone = 'good' | 'warn' | 'bad' | null;

export interface Chart {
    title: string;
    type: 'bar' | 'line';
    labels: string[];
    unit: string | null;
    series: { label: string; values: (number | null)[] }[];
}

export interface FigureTable {
    title: string | null;
    columns: { key: string; label: string; type: string }[];
    rows: Record<string, any>[];
    total: Record<string, any> | null;
}

export interface Figure {
    name: string;
    title: string;
    project_id: string | null;
    from: string;
    to: string;
    wide: boolean;
    subtitle: string | null;
    note: string | null;
    cards: { label: string; value: any; type: string; tone: FigureTone; href: string | null }[];
    charts: Chart[];
    tables: FigureTable[];
    words: { pick: Record<string, string>; status: Record<string, string> };
}

export interface FigureName {
    name: string;
    title: string;
    about: string;
    group: string;
    plan: string;
    open: boolean;
    subjects: string[];
}

export interface Area {
    area: string;
    label: string;
    kinds: { kind: string; many: string; plan: string; open: boolean; scope: string; write: boolean }[];
}

/** One answer for the whole visit. A failure is not kept, so the next page asks again. */
function once<T>(load: () => Promise<T>): () => Promise<T> {
    let answer: Promise<T> | null = null;

    return () =>
        (answer ??= load().catch((problem) => {
            answer = null;
            throw problem;
        }));
}
const kindsIn: Partial<Record<Locale, () => Promise<Record<string, Kind>>>> = {};

function loadKinds(locale: Locale): Promise<Record<string, Kind>> {
    kindsIn[locale] ??= once(() =>
        api<{ kinds: Kind[] }>('GET', 'kinds').then(({ kinds }) => Object.fromEntries(kinds.map((kind) => [kind.name, kind]))),
    );

    return kindsIn[locale]();
}

/** Loads something for a page and says what went wrong, in the reader's language. */
export function useLoad<T>(load: () => Promise<T>, on: unknown[]): { data: T | null; problem: string | null; again: () => void } {
    const { locale } = useText();
    const [state, setState] = useState<{ data: T | null; problem: string | null }>({ data: null, problem: null });
    const [round, setRound] = useState(0);
    useEffect(() => {
        let gone = false;
        load().then(
            (data) => !gone && setState({ data, problem: null }),
            (problem) => {
                if (!(problem instanceof ApiError)) {
                    throw problem;
                }
                if (!gone) {
                    setState({ data: null, problem: problem.text(locale) });
                }
            },
        );

        return () => {
            gone = true;
        };
        // The caller names what the answer depends on.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [...on, round, locale]);

    return { ...state, again: () => setRound((old) => old + 1) };
}

export function useKinds() {
    const { locale } = useText();

    return useLoad(() => loadKinds(locale), []);
}

/** People of the company, for "who does it". */
export const loadPeople = (): Promise<Member[]> => api<{ members: Member[] }>('GET', 'company/members').then((answer) => answer.members);

const MONEY = ['money', 'signedmoney', 'rate'];
export const isMoney = (type: string): boolean => MONEY.includes(type);
export const isNumber = (type: string): boolean => [...MONEY, 'qty', 'signed', 'number', 'int', 'percent', 'coord', 'share'].includes(type);

const month = (text: Texts, value: string): string => text.month(`${value}-15`);

/** Any value of any kind of record or report as people read it. */
export function show(
    text: Texts,
    type: string,
    value: Value,
    extra: { field?: KindField; refs?: Refs; words?: Record<string, string> } = {},
): string {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) {
        return type === 'sign' ? '' : '—';
    }
    const pick = (one: string): string => extra.field?.options?.find((option) => option.value === one)?.label ?? extra.words?.[one] ?? one;
    switch (type) {
        case 'money':
        case 'signedmoney':
        case 'rate': {
            const sum = Number(value);

            return `${sum < 0 ? '−' : ''}${text.amount(Math.abs(Number.isInteger(sum) ? sum : Number(sum.toFixed(2))))}`;
        }
        case 'qty':
        case 'signed':
        case 'number':
        case 'int':
            return text.amount(Number(value));
        case 'percent':
            return `${text.amount(Number(value))}%`;
        case 'date':
            return text.date(String(value));
        case 'month':
            return month(text, String(value));
        case 'pick':
        case 'status':
            return pick(String(value));
        case 'check':
            return text.t(value ? 'common.yes' : 'common.no');
        case 'unit':
            return text.label('units', String(value));
        case 'ref':
        case 'person':
        case 'project':
            return extra.refs?.[String(value)]?.title ?? '—';
        case 'refs':
            return (value as string[]).map((id) => extra.refs?.[id]?.title ?? '—').join(', ');
        case 'text':
        case 'area':
            // What a person typed stays as it is.
            return Array.isArray(value) ? value.join(', ') : String(value);
        default:
            return Array.isArray(value) ? value.join(', ') : String(value);
    }
}

/** An address inside the app out of what is given. Empty ones are left out. */
export const query = (values: Record<string, string | null | undefined>): string => {
    const text = new URLSearchParams(Object.entries(values).filter((pair): pair is [string, string] => !!pair[1])).toString();

    return text === '' ? '' : `?${text}`;
};

/** What can be made out of a record next: a bill out of a work order, a payment out of a bill. */
export const NEXT: Record<string, string[]> = {
    requisition: ['quote', 'order'],
    quote: ['order'],
    order: ['grn', 'payment'],
    grn: ['payment'],
    subcontract: ['subbill'],
    subbill: ['payment'],
    quotation: ['invoice', 'quotation'],
    bill: ['collection', 'price_adjustment'],
    invoice: ['collection'],
    sale: ['collection'],
    boq: ['rate_analysis', 'measurement'],
    equipment: ['equipment_use'],
    checklist_form: ['checklist'],
    drawing: ['drawing'],
};
