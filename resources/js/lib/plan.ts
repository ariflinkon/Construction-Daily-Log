import type { RecordLine } from '@/lib/works';

const DAY = 86_400_000;
export const dayNumber = (date: string): number => Math.round(Date.parse(`${date}T00:00:00Z`) / DAY);
export const dateOf = (day: number): string => new Date(day * DAY).toISOString().slice(0, 10);

/** The first and the last day a plan has to show, with some room, and where its months begin. */
export function span(
    activities: RecordLine[],
    milestones: RecordLine[],
    today: string,
): { from: number; days: number; months: { at: number; date: string }[] } {
    const dates = [
        today,
        ...activities.flatMap((one) => [one.data.starts, one.data.ends, one.data.base_starts, one.data.base_ends]),
        ...milestones.map((one) => one.data.date),
    ].filter((date): date is string => typeof date === 'string');
    const from = dayNumber(dates.reduce((a, b) => (a < b ? a : b))) - 3;
    const to = dayNumber(dates.reduce((a, b) => (a > b ? a : b))) + 14;
    const months = [];
    for (let day = from; day <= to; day++) {
        const date = dateOf(day);
        if (date.endsWith('-01') || day === from) {
            months.push({ at: day - from, date });
        }
    }

    return { from, days: to - from, months };
}
