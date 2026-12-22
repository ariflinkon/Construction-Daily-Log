import { Head, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { Form } from '@/components/form';
import { Sure } from '@/components/rows';
import { Button, Dialog, Notice, Section, Tag, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import type { Member, Role, Shared } from '@/types';

interface Invitation {
    id: string;
    email: string;
    role: Role;
    expires_at: string;
    link?: string;
}

const ROLES: Role[] = ['manager', 'engineer', 'accountant', 'storekeeper', 'viewer'];
/** The larger packages have these two. */
const LATER: Role[] = ['accountant', 'storekeeper'];

export default function Team({ members }: { members: Member[] }) {
    const { t, date } = useText();
    const { company, me } = usePage<Shared>().props;
    const owner = company!.rights['company.manage'];
    const canInvite = owner && !['read_only', 'suspended'].includes(company!.access.state);
    const { limit, used } = company!.access.usage.users;
    const [invitations, setInvitations] = useState<Invitation[]>([]);
    const [fresh, setFresh] = useState<Invitation | null>(null);
    const [copied, setCopied] = useState(false);
    const [open, setOpen] = useState<Member | null>(null);
    const { act, busy, problem } = useAct();
    const { parts } = company!.access;
    const roles = ROLES.filter((value) => parts.roles || !LATER.includes(value)).map((value) => ({ value, label: t(`role.${value}`) }));
    const load = useCallback(
        () => api<{ invitations: Invitation[] }>('GET', 'company/members').then((answer) => setInvitations(answer.invitations)),
        [],
    );

    useEffect(() => {
        if (owner) {
            void act('load', load);
        }
    }, [owner, act, load]);

    return (
        <>
            <Head title={t('nav.team')} />
            <Title note={limit === null ? undefined : t('team.used', { used, limit })}>{t('nav.team')}</Title>
            <ul className="sheet mb-8 divide-y divide-line">
                {members.map((member) => (
                    <li key={member.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                        <div className="min-w-0 flex-1 basis-60">
                            <p className="font-medium wrap-anywhere">
                                {member.name} {member.id === me!.id && <span className="font-normal text-soft">({t('team.you')})</span>}
                            </p>
                            <p className="text-sm wrap-anywhere text-soft">{member.email}</p>
                        </div>
                        <Tag>{t(`role.${member.role}`)}</Tag>
                        {['engineer', 'accountant'].includes(member.role) && member.can_approve && (
                            <Tag tone="good">{t('team.approves')}</Tag>
                        )}
                        {['manager', 'engineer'].includes(member.role) && member.can_money && <Tag>{t('team.sees_money')}</Tag>}
                        {owner && member.role !== 'owner' && (
                            <Button look="plain" onClick={() => setOpen(member)}>
                                {t('common.edit')}
                                <span className="sr-only">: {member.name}</span>
                            </Button>
                        )}
                    </li>
                ))}
            </ul>
            {canInvite && (
                <Section title={t('team.invite')} note={t('team.invite_note')}>
                    <div className="sheet p-5">
                        <Form
                            columns
                            reset
                            submit={t('team.make_link')}
                            values={{ role: 'engineer' }}
                            fields={[
                                { name: 'email', label: t('team.email'), type: 'email' },
                                { name: 'role', label: t('team.role'), type: 'select', options: roles },
                            ]}
                            onSend={async (values) => {
                                setFresh(await api<Invitation>('POST', 'company/invitations', { body: values }));
                                setCopied(false);
                                await load();
                            }}
                        />
                        {fresh?.link && (
                            <Notice tone="good" className="mt-4">
                                <p className="font-medium">{t('team.link_ready', { email: fresh.email })}</p>
                                <input
                                    readOnly
                                    className="field mt-2 text-ink"
                                    aria-label={t('team.link')}
                                    value={fresh.link}
                                    onFocus={(event) => event.target.select()}
                                />
                                <Button
                                    className="mt-3"
                                    onClick={() => void navigator.clipboard.writeText(fresh.link!).then(() => setCopied(true))}
                                >
                                    {t(copied ? 'common.copied' : 'common.copy')}
                                </Button>
                            </Notice>
                        )}
                    </div>
                </Section>
            )}
            {problem && <Notice tone="stop">{problem}</Notice>}
            {invitations.length > 0 && (
                <Section title={t('team.waiting')}>
                    <ul className="sheet divide-y divide-line">
                        {invitations.map((item) => (
                            <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2">
                                <span className="min-w-0 wrap-anywhere">
                                    {item.email}
                                    <span className="block text-sm text-soft">
                                        {t(`role.${item.role}`)}, {t('share.until', { date: date(item.expires_at) })}
                                    </span>
                                </span>
                                <Button
                                    look="quiet"
                                    disabled={busy !== null}
                                    onClick={() => void act('cancel', () => api('DELETE', `company/invitations/${item.id}`).then(load))}
                                >
                                    {t('team.cancel')}
                                    <span className="sr-only">: {item.email}</span>
                                </Button>
                            </li>
                        ))}
                    </ul>
                </Section>
            )}
            <Section title={t('team.roles')}>
                <dl className="sheet divide-y divide-line">
                    {(['owner', ...ROLES] as Role[]).map((role) => (
                        <div key={role} className="px-4 py-3 sm:grid sm:grid-cols-[12rem_1fr]">
                            <dt className="font-medium">{t(`role.${role}`)}</dt>
                            <dd className="text-soft">{t(`role.${role}_can`)}</dd>
                        </div>
                    ))}
                </dl>
            </Section>
            <Dialog title={open?.name ?? ''} open={open !== null} onClose={() => setOpen(null)}>
                {open && (
                    <div className="grid gap-4">
                        <Form
                            values={{ ...open }}
                            fields={[
                                { name: 'role', label: t('team.role'), type: 'select', options: roles },
                                {
                                    name: 'can_approve',
                                    label: t('team.may_approve'),
                                    type: 'check',
                                    when: (values) => ['engineer', 'accountant'].includes(values.role),
                                },
                                {
                                    name: 'can_money',
                                    label: t('team.may_money'),
                                    type: 'check',
                                    hint: t('team.may_money_note'),
                                    when: (values) => ['manager', 'engineer'].includes(values.role),
                                },
                            ]}
                            onSend={async (values) => {
                                await api('PATCH', `company/members/${open.id}`, { body: values });
                                await refresh('members');
                                setOpen(null);
                            }}
                        />
                        <div className="flex border-t border-line pt-3">
                            <Sure
                                label={t('team.remove')}
                                question={t('team.remove_sure', { name: open.name })}
                                onYes={async () => {
                                    await api('DELETE', `company/members/${open.id}`);
                                    await refresh('members', 'company');
                                    setOpen(null);
                                }}
                            />
                        </div>
                    </div>
                )}
            </Dialog>
        </>
    );
}
