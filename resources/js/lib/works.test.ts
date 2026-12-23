import { describe, expect, it } from 'vitest';
import { scale } from '@/components/figure';
import { boqRows, type Which, numberIn } from '@/lib/boq';
import { barWeight, concrete, readMix } from '@/lib/concrete';
import { dateOf, dayNumber, span } from '@/lib/plan';
import type { RecordLine } from '@/lib/works';

const line = (data: RecordLine['data']) => ({ data }) as RecordLine;

describe('concrete', () => {
    it('gives the known materials of 100 cft at 1:2:4', () => {
        // 154 cft dry, 22 cft a part: 17.6 bags, 44 cft of sand and 88 cft of khoa.
        expect(concrete(100, { cement: 1, sand: 2, stone: 4, dry: 1.54, waste: 0, water: 0.5 })).toEqual({
            bags: 18,
            exact: 17.6,
            sand: 44,
            stone: 88,
            water: 440,
            m3: 2.83,
        });
    });

    it('weighs bars and reads a mix', () => {
        expect(barWeight(16, 12)).toBeCloseTo(18.94, 2);
        expect(readMix('1:1.5:3')).toEqual([1, 1.5, 3]);
        expect(readMix('1:2')).toBeNull();
        expect(readMix('1:0:3')).toBeNull();
    });
});

describe('a BOQ from a spreadsheet', () => {
    const which: Which = { item_no: 0, about: 1, unit: 2, qty: 3, rate: 4, group: null };

    it('takes lines with a quantity, keeps headings as groups and counts what it leaves out', () => {
        const read = {
            head: 0,
            columns: which,
            rows: [
                ['No', 'Description', 'Unit', 'Qty', 'Rate'],
                [null, 'Earth work', null, null, null],
                ['1.1', 'Excavation', 'm3', '১,২৫০.৫', 'Tk 120'],
                ['1.2', 'Sand filling', null, 40, 900],
                [null, null, null, null, null],
            ],
        };
        expect(boqRows(read, which)).toEqual({
            rows: [{ item_no: '1.1', group: 'Earth work', about: 'Excavation', unit: 'm3', qty: 1250.5, rate: 120 }],
            left: 1,
        });
    });

    it('does not take words for a number', () => {
        expect(numberIn('as per site')).toBeNull();
        expect(numberIn(null)).toBeNull();
    });
});

describe('a plan and a scale', () => {
    it('counts days without a time zone', () => {
        expect(dayNumber('2027-03-01') - dayNumber('2027-02-28')).toBe(1);
        expect(dateOf(dayNumber('2026-12-31') + 1)).toBe('2027-01-01');
    });

    it('covers every activity, its first plan, the milestones and today', () => {
        const { from, days, months } = span(
            [line({ starts: '2027-01-10', ends: '2027-02-10', base_starts: '2027-01-05', base_ends: null })],
            [line({ date: '2027-03-01' })],
            '2027-01-20',
        );
        expect(dateOf(from)).toBe('2027-01-02');
        expect(dateOf(from + days)).toBe('2027-03-15');
        expect(months.map((month) => month.date)).toEqual(['2027-01-02', '2027-02-01', '2027-03-01']);
    });

    it('has round lines that hold every value', () => {
        expect(scale(0, 87)).toEqual([0, 25, 50, 75, 100]);
        expect(scale(-30, 60)).toEqual([-50, -25, 0, 25, 50, 75]);
        expect(scale(0, 0)).toEqual([0]);
    });
});
