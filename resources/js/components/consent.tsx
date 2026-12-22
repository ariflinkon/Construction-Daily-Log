import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Button, Dialog } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import type { Shared } from '@/types';

/** Asked once, before the first recording, photo or note goes to the AI service. */
export function Consent({ open, onClose, onAgree }: { open: boolean; onClose: () => void; onAgree: () => void }) {
    const { t } = useText();
    const free = usePage<Shared>().props.company?.access.ai_free;
    const { act, busy, problem } = useAct();
    const [agreed, setAgreed] = useState(false);

    return (
        <Dialog title={t('consent.title')} open={open} onClose={onClose}>
            <div className="grid gap-3">
                <p>{t(free ? 'consent.free' : 'consent.what')}</p>
                <p>{t('consent.promise')}</p>
                <label className="flex min-h-12 cursor-pointer items-center gap-3">
                    <input
                        type="checkbox"
                        className="size-5 shrink-0 accent-teal"
                        checked={agreed}
                        onChange={(event) => setAgreed(event.target.checked)}
                    />
                    <span className="font-medium">{t('consent.agree')}</span>
                </label>
                {problem && (
                    <p role="alert" className="font-medium text-stop">
                        {problem}
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    <Button
                        disabled={!agreed || busy !== null}
                        onClick={() =>
                            void act('agree', () => api('PATCH', 'me', { body: { ai_consent: true } })).then((user) => user && onAgree())
                        }
                    >
                        {t('consent.go_on')}
                    </Button>
                    <Button look="plain" onClick={onClose}>
                        {t('common.cancel')}
                    </Button>
                </div>
            </div>
        </Dialog>
    );
}
