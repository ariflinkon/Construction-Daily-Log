import { Head } from '@inertiajs/react';
import { ButtonAnchor, ButtonLink } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';

export default function NoPlan({ plans_url, has_company }: { plans_url: string; has_company: boolean }) {
    const { t } = useText();

    return (
        <>
            <Head title={t('no_plan.title')} />
            <h1 className="text-2xl font-bold">{t('no_plan.title')}</h1>
            <p className="mt-2 mb-6">{t('no_plan.text')}</p>
            <div className="flex flex-wrap gap-2">
                <ButtonAnchor href={plans_url}>{t('no_plan.go')}</ButtonAnchor>
                {has_company && (
                    <ButtonLink look="plain" href={to('/today')}>
                        {t('no_plan.open_company')}
                    </ButtonLink>
                )}
            </div>
            <p className="mt-6 text-soft">{t('no_plan.invited')}</p>
        </>
    );
}
