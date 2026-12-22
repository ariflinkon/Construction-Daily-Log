import { Head } from '@inertiajs/react';
import { Bar, ButtonAnchor, Facts, Notice, Section, Tag, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import type { Access } from '@/types';

const LINES = ['ai_logs', 'voice_minutes', 'storage_mb', 'users', 'projects', 'mobile_devices', 'desktop_devices'] as const;

/** What the plan holds and what is used. Buying happens at geckox.net only. */
export default function Plan({ access, plans_url }: { access: Access; plans_url: string }) {
    const { t, amount, date } = useText();
    const { state } = access;

    return (
        <>
            <Head title={t('nav.plan')} />
            <Title actions={<ButtonAnchor href={plans_url}>{t('plan.see')}</ButtonAnchor>}>{t('nav.plan')}</Title>
            {state === 'read_only' && (
                <Notice tone="gap" className="mb-5">
                    {t('plan.over')}
                </Notice>
            )}
            {state === 'suspended' && (
                <Notice tone="gap" className="mb-5">
                    {t('access.suspended')}
                </Notice>
            )}
            <div className="mb-8">
                <Facts
                    rows={[
                        [
                            t('nav.plan'),
                            <>
                                {access.plan_name ?? access.plan ?? t('plan.none')}{' '}
                                <Tag tone={['trial', 'active'].includes(state) ? 'good' : 'gap'}>{t(`plan.${state}`)}</Tag>
                            </>,
                        ],
                        [t('plan.ends'), access.ends_at && date(access.ends_at)],
                        [t('plan.grace_until'), state === 'grace' && access.grace_until ? date(access.grace_until) : null],
                        [t('plan.resets'), access.resets_at && date(access.resets_at)],
                        [t('plan.photos'), access.photos_per_log === null ? t('plan.no_limit') : amount(access.photos_per_log)],
                        [t('plan.summaries'), t(access.summary_reports ? 'common.yes' : 'common.no')],
                    ]}
                />
            </div>
            <Section title={t('plan.usage')}>
                <ul className="sheet divide-y divide-line">
                    {LINES.filter((name) =>
                        name === 'ai_logs' ? access.ai !== 'none' : name !== 'voice_minutes' || access.ai === 'full',
                    ).map((name) => {
                        const { used, limit, warn, full } = access.usage[name];

                        return (
                            <li key={name} className="px-4 py-3">
                                <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                                    <span className="font-medium">{t(`usage.${name}`)}</span>
                                    <span className={full ? 'font-semibold text-stop' : warn ? 'font-semibold text-gap' : 'text-soft'}>
                                        {limit === null
                                            ? t('plan.used_free', { used: amount(used) })
                                            : t('plan.used_of', { used: amount(used), limit: amount(limit) })}
                                    </span>
                                </div>
                                {limit !== null && (
                                    <Bar part={limit === 0 ? 0 : used / limit} tone={full ? 'stop' : warn ? 'gap' : 'teal'} />
                                )}
                            </li>
                        );
                    })}
                </ul>
            </Section>
        </>
    );
}
