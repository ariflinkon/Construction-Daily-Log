const BANGLA = '০১২৩৪৫৬৭৮৯';

export const banglaDigits = (text: string): string => text.replace(/\d/g, (digit) => BANGLA[Number(digit)]);

export const englishDigits = (text: string): string => text.replace(/[০-৯]/g, (digit) => String(BANGLA.indexOf(digit)));

/** 1,20,000 the way Bangladesh writes it. Fractions stay as they are. */
export function grouped(value: number): string {
    const [whole, rest] = String(Math.abs(value)).split('.');
    const last = whole.slice(-3);
    const front = whole.slice(0, -3).replace(/\B(?=(\d{2})+$)/g, ',');

    return (value < 0 ? '-' : '') + (front ? `${front},${last}` : last) + (rest ? `.${rest}` : '');
}

/** What somebody typed, in either digits and with commas. Null for nothing, NaN for something that is no number. */
export function readNumber(text: string): number | null {
    const plain = englishDigits(text).replace(/[,\s]/g, '');

    return plain === '' ? null : /^\d*\.?\d+$|^\d+\.$/.test(plain) ? Number(plain) : NaN;
}
