import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import bn from '@/lang/bn';
import en from '@/lang/en';
import { banglaDigits, englishDigits, grouped } from '@/lib/numbers';
import type { Locale, ProjectName, Shared } from '@/types';

export type Key = keyof typeof bn;
export type Params = Record<string, string | number>;

/** Text, numbers and dates in one language and one kind of digits. */
export function texts(locale: Locale, digits: Locale) {
    const messages: Record<Key, string> = locale === 'en' ? en : bn;
    const num = (value: string | number): string => (digits === 'bn' ? banglaDigits(String(value)) : englishDigits(String(value)));
    // Only counts change their digits, and not in the names of the two kinds of digits themselves. A name, an address or a report number stays as it was written.
    const t = (key: Key, params: Params = {}): string =>
        (key.startsWith('digits.') ? messages[key] : num(messages[key])).replace(/\{(\w+)\}/g, (whole, name: string) => {
            const value = params[name];

            return value === undefined ? whole : typeof value === 'number' ? num(value) : value;
        });
    const show = (at: string, options: Intl.DateTimeFormatOptions): string =>
        // A bare date means that day in Dhaka, wherever the phone thinks it is.
        num(
            new Intl.DateTimeFormat(locale === 'en' ? 'en-GB' : 'bn-BD-u-ca-gregory', { timeZone: 'Asia/Dhaka', ...options }).format(
                new Date(at.length === 10 ? `${at}T06:00:00Z` : at),
            ),
        );

    return {
        t,
        num,
        locale,
        /** For keys built from data. Falls back to the raw word, so nothing is ever blank. */
        label: (group: string, value: string | null | undefined): string => (value ? (messages[`${group}.${value}` as Key] ?? value) : ''),
        amount: (value: number): string => num(grouped(value)),
        project: (item: Pick<ProjectName, 'name_bn' | 'name_en'>): string =>
            locale === 'en' ? (item.name_en ?? item.name_bn) : item.name_bn,
        date: (at: string): string => show(at, { day: 'numeric', month: 'long', year: 'numeric' }),
        day: (at: string): string => show(at, { weekday: 'short', day: 'numeric', month: 'short' }),
        month: (at: string): string => show(at, { month: 'long', year: 'numeric' }),
        time: (at: string): string => show(at, { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit' }),
        /** 2:05 */
        clock: (ms: number): string => num(`${Math.floor(ms / 60_000)}:${String(Math.floor(ms / 1000) % 60).padStart(2, '0')}`),
        bytes: (size: number): string =>
            size < 1024 ** 2 ? `${num(Math.max(1, Math.round(size / 1024)))} KB` : `${num((size / 1024 ** 2).toFixed(1))} MB`,
        days: (at: string): number => Math.ceil((new Date(at).getTime() - Date.now()) / 86_400_000),
    };
}

export type Texts = ReturnType<typeof texts>;

export function useText(): Texts {
    // An error page may come before the server knows who is reading.
    const { locale = 'bn', digits = 'bn' } = usePage<Shared>().props;

    return useMemo(() => texts(locale, digits), [locale, digits]);
}

/** Today in Dhaka as 2026-12-22, for work done without a network. */
export const today = (): string =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
