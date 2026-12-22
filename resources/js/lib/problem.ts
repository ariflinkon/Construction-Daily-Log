import type { ApiError } from '@/lib/api';

/** Carries the reason why the AI did not start from the sender to the page of the log. */
const name = (log: string) => `sitelog-problem-${log}`;

export const keepProblem = (log: string, error: ApiError): void =>
    sessionStorage.setItem(name(log), JSON.stringify({ code: error.code, bn: error.bn, en: error.en }));

export function takeProblem(log: string): { code: string; bn: string; en: string } | null {
    const kept = sessionStorage.getItem(name(log));
    sessionStorage.removeItem(name(log));

    return kept ? JSON.parse(kept) : null;
}
