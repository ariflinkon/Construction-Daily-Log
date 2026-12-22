import { readNumber } from '@/lib/numbers';

export type Cell = string | number | null;
export const COLUMNS = ['item_no', 'group', 'about', 'unit', 'qty', 'rate'] as const;
export type Column = (typeof COLUMNS)[number];
export type Which = Record<Column, number | null>;

export interface Read {
    rows: Cell[][];
    columns: Which;
    head: number | null;
}

export interface BoqRow {
    item_no: string | null;
    group: string | null;
    about: string;
    unit: string;
    qty: number;
    rate: number | null;
}

const words = (cell: Cell | undefined): string => (cell === null || cell === undefined ? '' : String(cell).trim());

/** A cell with a number in it, also when it is written as "1,250.00". */
export function numberIn(cell: Cell | undefined): number | null {
    if (typeof cell === 'number') {
        return cell;
    }
    const value = readNumber(words(cell).replace(/^(?:tk|bdt|৳)\.?\s*/i, ''));

    return value === null || Number.isNaN(value) ? null : value;
}

/** The lines that have a quantity. A line of words alone is the heading of those below it. */
export function boqRows({ rows, head }: Read, which: Which): { rows: BoqRow[]; left: number } {
    const at = (row: Cell[], name: Column) => (which[name] === null ? undefined : row[which[name]]);
    const out: BoqRow[] = [];
    let left = 0;
    let group: string | null = null;
    for (const row of rows.slice(head === null ? 0 : head + 1)) {
        const about = words(at(row, 'about'));
        const qty = numberIn(at(row, 'qty'));
        const unit = words(at(row, 'unit'));
        if (about !== '' && qty !== null && qty > 0 && unit !== '') {
            out.push({
                item_no: words(at(row, 'item_no')).slice(0, 40) || null,
                group: (words(at(row, 'group')) || group)?.slice(0, 160) ?? null,
                about: about.slice(0, 1000),
                unit: unit.slice(0, 20),
                qty,
                rate: numberIn(at(row, 'rate')),
            });
        } else if (about !== '' && qty === null) {
            group = about;
        } else if (row.some((cell) => cell !== null)) {
            left++;
        }
    }

    return { rows: out, left };
}
