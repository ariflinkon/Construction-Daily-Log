import { Head } from '@inertiajs/react';
import { ButtonAnchor } from '@/components/ui';
import { type Key, useText } from '@/lib/i18n';
import { to } from '@/lib/path';

const KNOWN = [403, 404, 419, 429, 503];

export default function ErrorPage({ status }: { status: number }) {
    const { t } = useText();
    const which = KNOWN.includes(status) ? status : 500;

    return (
        <>
            <Head title={t(`error.${which}` as Key)} />
            <h1 className="text-2xl font-bold">{t(`error.${which}` as Key)}</h1>
            <p className="mt-2 mb-6">{t(`error.${which}_text` as Key)}</p>
            <ButtonAnchor href={to('/today')}>{t('error.home')}</ButtonAnchor>
        </>
    );
}
