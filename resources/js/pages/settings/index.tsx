import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { Form } from '@/components/form';
import { PushSwitch } from '@/components/push';
import { Button, ButtonAnchor, Notice, Section, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { digitChoices } from '@/pages/settings/branding';
import type { Locale, Profile, Shared } from '@/types';

interface Export {
    id: string;
    status: 'waiting' | 'building' | 'ready' | 'failed';
    files: { name: string; bytes: number }[];
    expires_at: string | null;
    created_at: string;
}

interface Props {
    user: { locale: Locale; digits: Locale; ai_consent: boolean };
    profile: Profile | null;
    audio_days: number;
}

export default function Settings({ user, profile, audio_days }: Props) {
    const { t } = useText();
    const { supportEmail, company } = usePage<Shared>().props;
    const { ai, ai_free } = company!.access;
    const { act, busy, problem } = useAct();

    return (
        <>
            <Head title={t('nav.settings')} />
            <Title>{t('nav.settings')}</Title>
            <Section title={t('settings.mine')}>
                <div className="sheet p-5">
                    <Form
                        columns
                        values={{ ...user }}
                        fields={[
                            {
                                name: 'locale',
                                label: t('settings.language'),
                                type: 'select',
                                options: [
                                    { value: 'bn', label: 'বাংলা' },
                                    { value: 'en', label: 'English' },
                                ],
                            },
                            { name: 'digits', label: t('settings.digits'), type: 'select', options: digitChoices(t) },
                        ]}
                        onSend={async (values) => {
                            await api('PATCH', 'me', { body: values });
                            router.reload();
                        }}
                    />
                </div>
            </Section>
            <PushSwitch />
            {(ai !== 'none' || user.ai_consent) && (
                <Section title={t('settings.ai')}>
                    <div className="sheet grid gap-3 p-5">
                        <p>{t(ai_free ? 'consent.free' : 'consent.what')}</p>
                        {ai === 'full' && <p>{t('settings.audio', { n: audio_days })}</p>}
                        <p className="font-medium">{t(user.ai_consent ? 'settings.ai_given' : 'settings.ai_not_given')}</p>
                        {user.ai_consent && (
                            <Button
                                look="plain"
                                className="justify-self-start"
                                disabled={busy !== null}
                                onClick={() =>
                                    void act('ai', () =>
                                        api('PATCH', 'me', { body: { ai_consent: false } }).then(() => refresh('user', 'me')),
                                    )
                                }
                            >
                                {t('settings.ai_stop')}
                            </Button>
                        )}
                        {problem && <Notice tone="stop">{problem}</Notice>}
                    </div>
                </Section>
            )}
            {profile && (
                <>
                    <Exports />
                    <Support profile={profile} />
                    <Deletion profile={profile} />
                </>
            )}
            <Section title={t('settings.help')}>
                <p>
                    <a className="link" href={`mailto:${supportEmail}`}>
                        {supportEmail}
                    </a>
                </p>
            </Section>
        </>
    );
}

/** Everything the company has, as ZIP files. It works with or without a running plan. */
function Exports() {
    const { t, bytes, date, time } = useText();
    const [exports, setExports] = useState<Export[]>([]);
    const { act, busy, problem } = useAct();
    const load = useCallback(() => api<{ exports: Export[] }>('GET', 'exports').then((answer) => setExports(answer.exports)), []);
    const running = exports.some((item) => ['waiting', 'building'].includes(item.status));

    useEffect(() => void act('load', load), [act, load]);
    useEffect(() => {
        if (running) {
            const timer = setInterval(() => void load().catch(() => undefined), 10_000);

            return () => clearInterval(timer);
        }
    }, [running, load]);

    return (
        <Section title={t('export.title')} note={t('export.note')}>
            <Button
                look="plain"
                disabled={busy !== null || running}
                onClick={() => void act('start', () => api('POST', 'exports').then(load))}
            >
                {t(running ? 'export.running' : 'export.start')}
            </Button>
            {problem && (
                <Notice tone="stop" className="mt-3">
                    {problem}
                </Notice>
            )}
            {exports.length > 0 && (
                <ul className="sheet mt-4 divide-y divide-line">
                    {exports.map((item) => (
                        <li key={item.id} className="px-4 py-3">
                            <p>
                                {time(item.created_at)}: {t(`export.${item.status}`)}
                                {item.status === 'ready' && item.expires_at && (
                                    <span className="text-soft">, {t('share.until', { date: date(item.expires_at) })}</span>
                                )}
                            </p>
                            {item.status === 'ready' && (
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {item.files.map((file, n) => (
                                        <ButtonAnchor
                                            key={file.name}
                                            look="plain"
                                            href={to(`/api/v1/exports/${item.id}/files/${n + 1}`)}
                                            download={file.name}
                                        >
                                            {file.name} ({bytes(file.bytes)})
                                        </ButtonAnchor>
                                    ))}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}

function Support({ profile }: { profile: Profile }) {
    const { t, time } = useText();
    const { act, busy, problem } = useAct();
    const allow = (hours: number) =>
        void act('allow', () => api('POST', 'company/support', { body: { hours } }).then(() => refresh('profile')));

    return (
        <Section title={t('support.title')} note={t('support.note')}>
            {profile.support_until ? (
                <div className="flex flex-wrap items-center gap-3">
                    <p className="font-medium">{t('support.until', { time: time(profile.support_until) })}</p>
                    <Button look="plain" disabled={busy !== null} onClick={() => allow(0)}>
                        {t('support.stop')}
                    </Button>
                </div>
            ) : (
                <div className="flex flex-wrap gap-2">
                    {[24, 72, 168].map((hours) => (
                        <Button key={hours} look="plain" disabled={busy !== null} onClick={() => allow(hours)}>
                            {t('support.allow', { n: hours / 24 })}
                        </Button>
                    ))}
                </div>
            )}
            {problem && (
                <Notice tone="stop" className="mt-3">
                    {problem}
                </Notice>
            )}
        </Section>
    );
}

function Deletion({ profile }: { profile: Profile }) {
    const { t, date } = useText();
    const { act, busy, problem } = useAct();
    const [open, setOpen] = useState(false);
    const end = profile.delete_requested_at && new Date(new Date(profile.delete_requested_at).getTime() + 30 * 86_400_000).toISOString();

    return (
        <Section title={t('delete.title')} note={t('delete.note')}>
            {end ? (
                <div className="grid justify-items-start gap-3">
                    <Notice tone="stop">{t('delete.on', { date: date(end) })}</Notice>
                    <Button
                        disabled={busy !== null}
                        onClick={() => void act('keep', () => api('DELETE', 'company/deletion').then(() => refresh('profile', 'company')))}
                    >
                        {t('delete.keep')}
                    </Button>
                </div>
            ) : open ? (
                <div className="sheet p-5">
                    <Form
                        look="danger"
                        submit={t('delete.start')}
                        fields={[{ name: 'confirm', label: t('delete.confirm', { name: profile.name }) }]}
                        onSend={async (values) => {
                            await api('POST', 'company/deletion', { body: values });
                            await refresh('profile', 'company');
                            setOpen(false);
                        }}
                    />
                </div>
            ) : (
                <Button look="danger" onClick={() => setOpen(true)}>
                    {t('delete.title')}
                </Button>
            )}
            {problem && (
                <Notice tone="stop" className="mt-3">
                    {problem}
                </Notice>
            )}
        </Section>
    );
}
