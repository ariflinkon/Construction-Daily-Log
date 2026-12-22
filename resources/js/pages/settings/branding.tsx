import { Head } from '@inertiajs/react';
import { type ChangeEvent, useState } from 'react';
import { Form } from '@/components/form';
import { Button, Section, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Profile } from '@/types';

/** How the printed reports look and who signs them. */
export default function Branding({ profile }: { profile: Profile }) {
    const { t } = useText();
    const languages = [
        { value: 'bn', label: t('report.bn') },
        { value: 'en', label: t('report.en') },
    ];
    const save = async (values: Record<string, unknown>) => {
        await api('PATCH', 'company', { body: { ...values, lock_version: profile.lock_version } });
        await refresh('profile', 'company');
    };

    return (
        <>
            <Head title={t('nav.branding')} />
            <Title note={t('branding.note')}>{t('nav.branding')}</Title>
            <Section title={t('branding.company')}>
                <div className="sheet p-5">
                    <Form
                        columns
                        values={{ ...profile }}
                        fields={[
                            { name: 'name', label: t('branding.name'), max: 160, wide: true },
                            { name: 'name_bn', label: t('branding.name_bn'), max: 160, optional: true },
                            { name: 'name_en', label: t('branding.name_en'), max: 160, optional: true },
                            { name: 'address_bn', label: t('branding.address_bn'), max: 300, optional: true },
                            { name: 'address_en', label: t('branding.address_en'), max: 300, optional: true },
                            { name: 'phone', label: t('branding.phone'), type: 'tel', optional: true },
                            { name: 'email', label: t('branding.email'), type: 'email', optional: true },
                            { name: 'report_language', label: t('report.language'), type: 'select', options: languages },
                            { name: 'report_digits', label: t('branding.digits'), type: 'select', options: digitChoices(t) },
                            { name: 'color', label: t('branding.color'), type: 'color' },
                            { name: 'photo_date_stamp', label: t('branding.stamp'), type: 'check' },
                            { name: 'footer', label: t('branding.footer'), max: 200, optional: true, wide: true },
                        ]}
                        onSend={save}
                    />
                </div>
            </Section>
            <Section title={t('branding.images')} note={t('branding.images_note')}>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Picture name="logo" title={t('branding.logo')} there={profile.has_logo} version={profile.lock_version} />
                    <Picture name="seal" title={t('branding.seal')} there={profile.has_seal} version={profile.lock_version} />
                </div>
            </Section>
            <Section title={t('branding.signers')} note={t('branding.signers_note')}>
                <div className="grid gap-4">
                    {profile.signatories.map((person) => (
                        <div key={person.slot} className="sheet grid gap-4 p-5 lg:grid-cols-[1fr_18rem]">
                            <div>
                                <h3 className="mb-3 text-base">{t(`signer.${person.slot}`)}</h3>
                                <Form
                                    columns
                                    values={{ ...person }}
                                    fields={[
                                        { name: 'name', label: t('branding.signer_name'), max: 120, optional: true },
                                        { name: 'title', label: t('branding.signer_title'), max: 120, optional: true },
                                    ]}
                                    onSend={(values) => save({ signatories: [{ slot: person.slot, ...values }] })}
                                />
                            </div>
                            <Picture
                                name={`signature-${person.slot}`}
                                title={t('branding.signature')}
                                there={person.has_signature}
                                version={profile.lock_version}
                            />
                        </div>
                    ))}
                </div>
            </Section>
        </>
    );
}

export const digitChoices = (t: ReturnType<typeof useText>['t']) => [
    { value: 'bn', label: t('digits.bn') },
    { value: 'en', label: t('digits.en') },
];

function Picture({ name, title, there, version }: { name: string; title: string; there: boolean; version: number }) {
    const { t } = useText();
    const { act, busy, problem } = useAct();
    const [round, setRound] = useState(0);

    function choose(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        event.target.value = '';
        if (!file) {
            return;
        }
        const body = new FormData();
        body.append('file', file);
        void act('send', async () => {
            await api('POST', `company/images/${name}`, { body });
            await refresh('profile');
            setRound((n) => n + 1);
        });
    }

    return (
        <div className="rounded-xl border border-line bg-sheet p-4">
            <p className="mb-2 font-medium">{title}</p>
            {/* Printed on white paper, so it is shown on white in both themes. */}
            <div className="mb-3 grid h-28 place-items-center rounded-lg border border-line bg-white p-2">
                {there ? (
                    <img
                        src={to(`/api/v1/company/images/${name}?v=${version}-${round}`)}
                        alt={title}
                        className="max-h-24 max-w-full object-contain"
                    />
                ) : (
                    <span className="text-sm text-[#55605b]">{t('branding.no_image')}</span>
                )}
            </div>
            <div className="flex flex-wrap gap-2">
                <label className="relative inline-flex min-h-11 cursor-pointer items-center rounded-xl border border-edge px-4 font-semibold hover:bg-sunk has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-teal">
                    {t(busy === 'send' ? 'common.saving' : there ? 'branding.change' : 'branding.choose')}
                    <span className="sr-only">: {title}</span>
                    <input
                        type="file"
                        accept="image/png,image/jpeg,image/webp"
                        className="absolute inset-0 cursor-pointer opacity-0"
                        disabled={busy !== null}
                        onChange={choose}
                    />
                </label>
                {there && (
                    <Button
                        look="quiet"
                        disabled={busy !== null}
                        onClick={() => void act('remove', () => api('DELETE', `company/images/${name}`).then(() => refresh('profile')))}
                    >
                        {t('common.delete')}
                        <span className="sr-only">: {title}</span>
                    </Button>
                )}
            </div>
            {problem && (
                <p role="alert" className="mt-2 font-medium text-stop">
                    {problem}
                </p>
            )}
        </div>
    );
}
