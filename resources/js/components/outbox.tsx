import { Link } from '@inertiajs/react';
import { useEffect, useState, useSyncExternalStore } from 'react';
import { Bar, Button, ButtonLink, Dialog } from '@/components/ui';
import { type Draft, drafts, mediaOf, onChange, removeDraft } from '@/lib/device';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { retry, sending } from '@/lib/sender';

type Line = Draft & { voices: number; photos: number };

/** Everything captured on this phone that the server does not have yet, newest work last. */
export function useDrafts(owner: string): Line[] {
    const [list, setList] = useState<Line[]>([]);
    useEffect(() => {
        let here = true;
        const load = async () => {
            const found = await Promise.all(
                (await drafts(owner)).map(async (draft) => {
                    const media = await mediaOf(draft.id);

                    return {
                        ...draft,
                        voices: media.filter((item) => item.kind === 'voice').length,
                        photos: media.filter((item) => item.kind === 'photo').length,
                    };
                }),
            );
            if (here) {
                setList(found);
            }
        };
        void load().catch(() => undefined);
        const off = onChange(() => void load().catch(() => undefined));

        return () => {
            here = false;
            off();
        };
    }, [owner]);

    return list;
}

export const useSending = () => useSyncExternalStore(sending.subscribe, sending.get, sending.get);

/** Unfinished work on this phone, with its real state and what to do about it. */
export function Outbox({ owner }: { owner: string }) {
    const { t, locale, day } = useText();
    const list = useDrafts(owner);
    const now = useSending();
    const [doomed, setDoomed] = useState<Line | null>(null);
    if (list.length === 0) {
        return null;
    }

    return (
        <section className="sheet mb-6 divide-y divide-line" aria-label={t('outbox.title')}>
            <h2 className="px-4 py-3 text-lg">{t('outbox.title')}</h2>
            {list.map((draft) => {
                const active = now.id === draft.id && !now.waiting;

                return (
                    <div key={draft.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                        <div className="min-w-0 flex-1 basis-60">
                            <p className="font-medium wrap-anywhere">
                                {draft.project_name}, {day(draft.date)}
                            </p>
                            <p className={draft.error ? 'text-stop' : 'text-soft'} role={draft.error ? 'alert' : undefined}>
                                {draft.error
                                    ? draft.error[locale]
                                    : draft.state === 'open'
                                      ? t('outbox.open', { voices: draft.voices, photos: draft.photos })
                                      : active
                                        ? t('outbox.sending')
                                        : now.signedOut
                                          ? t('outbox.signed_out')
                                          : t('outbox.waiting')}
                            </p>
                            {active && now.total > 0 && (
                                <div className="mt-2">
                                    <Bar part={now.done / now.total} />
                                </div>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {draft.state === 'open' && !draft.more && (
                                <ButtonLink look="plain" href={to(`/logs/new?draft=${draft.id}`)}>
                                    {t('outbox.continue')}
                                </ButtonLink>
                            )}
                            {draft.more && draft.state === 'open' && (
                                <ButtonLink look="plain" href={to(`/logs/${draft.log_id}`)}>
                                    {t('outbox.continue')}
                                </ButtonLink>
                            )}
                            {draft.error?.code === 'LOG_EXISTS' && draft.error.log_id && (
                                <Button look="plain" onClick={() => void retry(draft.id, { log_id: draft.error!.log_id!, more: true })}>
                                    {t('outbox.add_to_existing')}
                                </Button>
                            )}
                            {draft.state === 'ready' && !active && draft.error?.code !== 'LOG_EXISTS' && (
                                <Button look="plain" onClick={() => void retry(draft.id)}>
                                    {t('common.try_again')}
                                </Button>
                            )}
                            {(draft.error || draft.state === 'open') && (
                                <Button look="quiet" onClick={() => setDoomed(draft)}>
                                    {t('common.delete')}
                                </Button>
                            )}
                        </div>
                    </div>
                );
            })}
            <Dialog title={t('outbox.delete_title')} open={doomed !== null} onClose={() => setDoomed(null)}>
                <p>{t('outbox.delete_text')}</p>
                <div className="mt-5 flex flex-wrap gap-2">
                    <Button
                        look="danger"
                        onClick={() => {
                            void removeDraft(doomed!.id);
                            setDoomed(null);
                        }}
                    >
                        {t('common.delete')}
                    </Button>
                    <Button look="plain" onClick={() => setDoomed(null)}>
                        {t('common.keep')}
                    </Button>
                </div>
            </Dialog>
            {list.some((draft) => draft.error?.code.endsWith('QUOTA_REACHED') || draft.error?.code === 'READ_ONLY') && (
                <p className="px-4 py-3">
                    <Link className="link" href={to('/plan')}>
                        {t('access.see_plan')}
                    </Link>
                </p>
            )}
        </section>
    );
}
