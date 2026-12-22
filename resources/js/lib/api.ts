import { to } from '@/lib/path';
import type { Locale } from '@/types';

/** A refusal of the server, or no answer at all (code NETWORK). */
export class ApiError extends Error {
    constructor(
        readonly code: string,
        readonly status: number,
        readonly bn: string,
        readonly en: string,
        readonly details: Record<string, any> = {},
        readonly retryAfter: number | null = null,
    ) {
        super(code);
    }

    text(locale: Locale): string {
        return locale === 'en' ? this.en : this.bn;
    }

    /** The same request may work later without anybody changing anything. */
    get passing(): boolean {
        return this.status === 0 || this.status === 429 || this.status >= 500 || this.code === 'REQUEST_IN_PROGRESS';
    }

    get fields(): Record<string, string[]> {
        return this.details.fields ?? {};
    }
}

const silent = () =>
    new ApiError(
        'NETWORK',
        0,
        'ইন্টারনেট সংযোগ নেই, বা সার্ভার উত্তর দিচ্ছে না। সংযোগ এলে আবার চেষ্টা করুন।',
        'There is no connection, or the server does not answer. Try again when you are online.',
    );

/** Our cookie has the longer path, so the browser lists it before the one of the main site. */
const token = (): string => decodeURIComponent(/(?:^|; )XSRF-TOKEN=([^;]*)/.exec(document.cookie)?.[1] ?? '');

export interface Options {
    body?: unknown;
    /** Bytes to send as they are, with their checksum. */
    raw?: { bytes: BodyInit; sha256: string };
    /** Repeating a request with the same key gives the same answer and makes nothing twice. */
    key?: string;
    signal?: AbortSignal;
}

export async function api<T = any>(
    method: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE',
    path: string,
    { body, raw, key, signal }: Options = {},
    again = true,
): Promise<T> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (method !== 'GET') {
        headers['X-XSRF-TOKEN'] = token();
        headers['Idempotency-Key'] = key ?? crypto.randomUUID();
    }
    if (raw) {
        headers['Content-Type'] = 'application/octet-stream';
        headers['X-Part-SHA256'] = raw.sha256;
    } else if (body !== undefined && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
    }
    let response: Response;
    let answer: any;
    try {
        response = await fetch(to(`/api/v1/${path}`), {
            method,
            headers,
            signal,
            credentials: 'same-origin',
            body: raw?.bytes ?? (body instanceof FormData ? body : body === undefined ? undefined : JSON.stringify(body)),
        });
        answer = await response.json();
    } catch (error) {
        if (signal?.aborted) {
            throw error;
        }
        throw silent();
    }
    if (answer?.ok) {
        return answer.data as T;
    }
    const refusal = answer?.error;
    if (!refusal) {
        throw silent();
    }
    if (refusal.code === 'CSRF' && again) {
        // The page was open for long. Any page of ours brings a fresh token.
        await fetch(to('/up'), { credentials: 'same-origin' }).catch(() => undefined);

        return api(method, path, { body, raw, key, signal }, false);
    }
    throw new ApiError(
        refusal.code,
        response.status,
        refusal.message_bn,
        refusal.message,
        refusal.details ?? {},
        Number(response.headers.get('Retry-After')) || null,
    );
}
