import { describe, expect, it } from 'vitest';
import { banglaDigits, englishDigits, grouped, readNumber } from '@/lib/numbers';

describe('numbers', () => {
    it('writes and reads both kinds of digits', () => {
        expect(banglaDigits('R1 350.5')).toBe('R১ ৩৫০.৫');
        expect(englishDigits('৩৫০')).toBe('350');
    });

    it('groups the way Bangladesh writes', () => {
        expect([0, 999, 1000, 120000, 12345678.25].map(grouped)).toEqual(['0', '999', '1,000', '1,20,000', '1,23,45,678.25']);
    });

    it('reads what people type', () => {
        expect(readNumber(' ১,২০,০০০ ')).toBe(120000);
        expect(readNumber('.5')).toBe(0.5);
        expect(readNumber('')).toBeNull();
        expect(readNumber('ten')).toBeNaN();
        expect(readNumber('-4')).toBeNaN();
    });
});
