import type { Shared } from '@/types';

/** Names whose captures are whose on a shared phone: this person in this company. */
export const ownerOf = ({ me, company }: Pick<Shared, 'me' | 'company'>): string | null =>
    me && company ? `${me.id}:${company.id}` : null;
