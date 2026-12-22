import { expect, it } from 'vite-plus/test';
import bn from '@/lang/bn';
import en from '@/lang/en';
import { texts } from '@/lib/i18n';
import { readRow, rowText, showRow } from '@/lib/rows';
import { firstDay } from '@/pages/summaries';
import type { FieldRule, Lists } from '@/types';

const holes = (text: string) => (text.match(/\{\w+\}/g) ?? []).sort();
const rule = (name: string, type: FieldRule['type'], required = false): FieldRule => ({ name, type, required, max: 160, options: null });
const materials = [
    rule('name', 'text', true),
    rule('received', 'number'),
    rule('used', 'number'),
    rule('unit', 'text'),
    rule('supplier', 'text'),
];
const lists = { units: ['bag', 'ton'] } as Lists;

it('has the same texts and the same blanks in both languages', () => {
    expect(Object.keys(en).sort()).toEqual(Object.keys(bn).sort());
    for (const key of Object.keys(bn) as (keyof typeof bn)[]) {
        expect([key, holes(en[key])]).toEqual([key, holes(bn[key])]);
        expect(en[key].trim()).not.toBe('');
    }
});

it('says that a number was not mentioned instead of showing zero', () => {
    const row = { name: 'সিমেন্ট', received: 1200, used: null, unit: 'bag', supplier: null };
    expect(rowText('materials', row, materials, texts('bn', 'bn'))).toEqual({
        title: 'সিমেন্ট',
        rest: ['এসেছে: ১,২০০ ব্যাগ', 'খরচ: উল্লেখ নেই'],
    });
});

it('keeps a unit by its code whatever language it was typed in', () => {
    const bangla = texts('bn', 'bn');
    expect(readRow({ name: 'সিমেন্ট', unit: 'ব্যাগ' }, lists, bangla).unit).toBe('bag');
    expect(readRow({ name: 'তার', unit: 'কয়েল' }, lists, bangla).unit).toBe('কয়েল');
    expect(showRow({ name: 'সিমেন্ট', unit: 'bag' }, bangla).unit).toBe('ব্যাগ');
});

it('shows a day in Dhaka, whatever the clock of the phone says', () => {
    expect(texts('en', 'en').date('2026-12-22')).toBe('22 December 2026');
    expect(texts('bn', 'bn').date('2026-12-22')).toBe('২২ ডিসেম্বর, ২০২৬');
    expect(texts('en', 'bn').date('2026-12-21T19:00:00Z')).toBe('২২ December ২০২৬');
});

it('finds the first day of a week or a month', () => {
    expect(firstDay('2026-12-22', 'weekly')).toBe('2026-12-16');
    expect(firstDay('2026-12-31', 'monthly')).toBe('2026-12-01');
    expect(firstDay('2026-02-28', 'monthly')).toBe('2026-02-01');
    expect(firstDay('2026-12-22', 'monthly')).toBe('2026-11-23');
    expect(firstDay('2026-03-30', 'monthly')).toBe('2026-03-01');
    expect(firstDay('2026-01-05', 'monthly')).toBe('2025-12-06');
});
