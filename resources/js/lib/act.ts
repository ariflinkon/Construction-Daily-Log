import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { ApiError } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

/** Runs one action at a time and keeps what went wrong, in the reader's language. */
export function useAct() {
    const { locale } = useText();
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<ApiError | null>(null);
    const act = useCallback(async <T>(name: string, work: () => Promise<T>): Promise<T | undefined> => {
        setBusy(name);
        setError(null);
        try {
            return await work();
        } catch (problem) {
            if (!(problem instanceof ApiError)) {
                throw problem;
            }
            setError(problem);
        } finally {
            setBusy(null);
        }
    }, []);

    return { act, busy, error, problem: error?.text(locale) ?? null, clear: () => setError(null) };
}

/** Loads the page's own data again after a change through the API. */
export const refresh = (...only: string[]): Promise<void> =>
    new Promise((resolve) => router.reload({ only: only.length > 0 ? only : undefined, onFinish: () => resolve() }));

/** A form that a page of ours takes, not the API. Errors come back in the shape of the API. */
export const post = (path: string, data: Record<string, any>): Promise<void> =>
    new Promise((resolve, reject) =>
        router.post(to(path), data, {
            onSuccess: () => resolve(),
            onError: (errors) =>
                reject(
                    new ApiError('VALIDATION_FAILED', 422, '', '', {
                        fields: Object.fromEntries(Object.entries(errors).map(([name, message]) => [name, [message]])),
                    }),
                ),
        }),
    );
