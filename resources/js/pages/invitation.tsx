import { Head, usePage } from '@inertiajs/react';
import { Button, ButtonAnchor, Notice } from '@/components/ui';
import { signOut } from '@/layouts/app';
import { post, useAct } from '@/lib/act';
import { useText } from '@/lib/i18n';
import type { Role, Shared } from '@/types';

interface Props {
    company: string;
    email: string;
    role: Role;
    token: string;
    matches: boolean;
    verified: boolean;
}

export default function Invitation({ company, email, role, token, matches, verified }: Props) {
    const { t } = useText();
    const { site } = usePage<Shared>().props;
    const { act, busy, problem } = useAct();

    return (
        <>
            <Head title={t('invitation.title')} />
            <h1 className="text-2xl font-bold wrap-anywhere">{t('invitation.join', { company })}</h1>
            <p className="mt-2 mb-6">{t('invitation.as', { role: t(`role.${role}`) })}</p>
            {!matches ? (
                <div className="grid justify-items-start gap-4">
                    <Notice tone="gap">{t('invitation.other', { email })}</Notice>
                    <Button onClick={() => void signOut()}>{t('nav.logout')}</Button>
                </div>
            ) : !verified ? (
                <div className="grid justify-items-start gap-4">
                    <Notice tone="gap">{t('invitation.verify')}</Notice>
                    <ButtonAnchor href={`${site}/account`}>{t('nav.account')}</ButtonAnchor>
                </div>
            ) : (
                <Button disabled={busy !== null} onClick={() => void act('join', () => post(`/invitations/${token}`, {}))}>
                    {t('invitation.accept')}
                </Button>
            )}
            {problem && (
                <Notice tone="stop" className="mt-4">
                    {problem}
                </Notice>
            )}
        </>
    );
}
