import { Head, usePage } from '@inertiajs/react';
import { Copy } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { Form, type Values } from '@/components/form';
import { Sure } from '@/components/rows';
import { Button, ButtonLink, Notice, Section, Tag, Title, Waiting } from '@/components/ui';
import { PlanTag } from '@/components/works';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { useLoad } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Options {
    options: {
        approval_limit: number | null;
        tds: number | null;
        vds: number | null;
        vat: number | null;
        retention: number | null;
        mail_daily: string[];
        mail_weekly: string[];
        mail_monthly: string[];
        mail_alerts: boolean;
        missing_log_at: string | null;
        fuel_over: number | null;
    };
    mail_works: boolean;
}

/** What the owner sets once: rates, limits, mails, and what clients and other programs may see. */
export default function Connect({ projects, parts }: { projects: ProjectName[]; parts: string[] }) {
    const { t } = useText();
    const { access } = usePage<Shared>().props.company!;
    const { data, problem, again } = useLoad(() => api<Options>('GET', 'options'), []);

    return (
        <>
            <Head title={t('nav.connect')} />
            <Title note={t('connect.note')}>{t('nav.connect')}</Title>
            {problem && <Notice tone="stop">{problem}</Notice>}
            {!data && !problem && <Waiting>{t('common.loading')}</Waiting>}
            {data && (
                <>
                    <Rates data={data} onDone={again} />
                    <Mails data={data} onDone={again} />
                </>
            )}
            <Gate title={t('portal.title')} note={t('portal.note')} open={access.parts.portal}>
                <Portals projects={projects} parts={parts} />
            </Gate>
            <Gate title={t('keys.title')} note={t('keys.note')} open={access.parts.api}>
                <Keys />
            </Gate>
            <Gate title={t('hooks.title')} note={t('hooks.note')} open={access.parts.api}>
                <Hooks />
            </Gate>
        </>
    );
}

function Gate({ title, note, open, children }: { title: string; note: string; open: boolean; children: ReactNode }) {
    const { t } = useText();

    return (
        <Section title={title} note={note}>
            {!open && (
                <Notice className="mb-3">
                    {t('works.not_in_plan')} <PlanTag plan="business" />{' '}
                    <ButtonLink look="quiet" href={to('/plan')}>
                        {t('access.see_plan')}
                    </ButtonLink>
                </Notice>
            )}
            {/* What was opened to others stays here, so that it can be closed. */}
            {children}
        </Section>
    );
}

const save = (values: Values) => api<Options>('PUT', 'options', { body: values });

function Rates({ data, onDone }: { data: Options; onDone: () => void }) {
    const { t } = useText();
    const { parts } = usePage<Shared>().props.company!.access;

    return (
        <Section title={t('rates.title')} note={t('rates.note')}>
            <div className="sheet p-5">
                <Form
                    columns
                    values={{ ...data.options }}
                    fields={[
                        { name: 'vat', label: t('rates.vat'), type: 'number', optional: true },
                        { name: 'tds', label: t('rates.tds'), type: 'number', optional: true },
                        { name: 'vds', label: t('rates.vds'), type: 'number', optional: true },
                        { name: 'retention', label: t('rates.retention'), type: 'number', optional: true },
                        ...(parts.limits
                            ? [
                                  {
                                      name: 'approval_limit',
                                      label: t('rates.limit'),
                                      type: 'number' as const,
                                      optional: true,
                                      hint: t('rates.limit_hint'),
                                  },
                              ]
                            : []),
                        { name: 'fuel_over', label: t('rates.fuel'), type: 'number', optional: true, hint: t('rates.fuel_hint') },
                        { name: 'missing_log_at', label: t('rates.missing'), optional: true, max: 5, hint: t('rates.missing_hint') },
                    ]}
                    onSend={async (values) => {
                        await save(values);
                        onDone();
                    }}
                />
            </div>
        </Section>
    );
}

const list = (text: string | null): string[] =>
    String(text ?? '')
        .split(/[,;\s]+/)
        .filter(Boolean);

function Mails({ data, onDone }: { data: Options; onDone: () => void }) {
    const { t } = useText();
    const { parts } = usePage<Shared>().props.company!.access;
    const { options } = data;
    const names = ['mail_daily', 'mail_weekly', 'mail_monthly'] as const;

    return (
        <Section title={t('mails.title')} note={t('mails.note')}>
            {!data.mail_works && (
                <Notice tone="gap" className="mb-3">
                    {t('mails.not_ready')}
                </Notice>
            )}
            <div className="sheet p-5">
                <Form
                    values={{
                        mail_alerts: options.mail_alerts,
                        ...Object.fromEntries(names.map((name) => [name, options[name].join(', ')])),
                    }}
                    fields={[
                        { name: 'mail_alerts', label: t('mails.alerts'), type: 'check' },
                        ...(parts.mail
                            ? names.map((name) => ({
                                  name,
                                  label: t(`mails.${name}`),
                                  type: 'textarea' as const,
                                  rows: 2,
                                  optional: true,
                                  hint: t('mails.hint'),
                              }))
                            : []),
                    ]}
                    onSend={async (values) => {
                        await save({
                            mail_alerts: values.mail_alerts,
                            ...(parts.mail ? Object.fromEntries(names.map((name) => [name, list(values[name])])) : {}),
                        });
                        onDone();
                    }}
                />
                {!parts.mail && (
                    <p className="mt-4 text-soft">
                        {t('mails.business')} <PlanTag plan="business" />
                    </p>
                )}
            </div>
        </Section>
    );
}

/** Something that is shown this one time. */
function Secret({ label, value }: { label: string; value: string }) {
    const { t } = useText();
    const [copied, setCopied] = useState(false);

    return (
        <Notice tone="good" className="mt-4">
            <p className="font-medium">{label}</p>
            <input readOnly className="field mt-2 text-ink" aria-label={label} value={value} onFocus={(event) => event.target.select()} />
            <Button className="mt-3" onClick={() => void navigator.clipboard.writeText(value).then(() => setCopied(true))}>
                <Copy className="size-5" aria-hidden />
                {t(copied ? 'common.copied' : 'common.copy')}
            </Button>
        </Notice>
    );
}

interface Portal {
    id: string;
    name: string;
    project: string;
    parts: string[];
    url: string;
    views: number;
    seen_at: string | null;
}

function Portals({ projects, parts }: { projects: ProjectName[]; parts: string[] }) {
    const { t, project, label, time, num } = useText();
    const { access } = usePage<Shared>().props.company!;
    const { data, problem, again } = useLoad(() => api<{ portals: Portal[] }>('GET', 'portals'), []);
    const [fresh, setFresh] = useState<Portal | null>(null);

    return (
        <>
            {problem && <Notice tone="stop">{problem}</Notice>}
            {data && data.portals.length > 0 && (
                <ul className="sheet mb-4 divide-y divide-line">
                    {data.portals.map((one) => (
                        <li key={one.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                            <span className="min-w-0 flex-1 basis-60">
                                <span className="font-medium">{one.name}</span> <Tag>{one.project}</Tag>
                                <span className="block text-sm text-soft">
                                    {one.parts.map((part) => label('portal.parts', part)).join(', ')}
                                </span>
                                <span className="block text-sm text-soft">
                                    {t('portal.views', { n: num(one.views) })}
                                    {one.seen_at && `, ${t('portal.seen', { time: time(one.seen_at) })}`}
                                </span>
                                <a className="link text-sm wrap-anywhere" href={one.url} target="_blank" rel="noreferrer">
                                    {t('portal.open')}
                                </a>
                            </span>
                            <Sure
                                label={t('portal.close')}
                                question={t('portal.close_sure', { name: one.name })}
                                onYes={async () => {
                                    await api('DELETE', `portals/${one.id}`);
                                    again();
                                }}
                            />
                        </li>
                    ))}
                </ul>
            )}
            {access.parts.portal && (
                <div className="sheet p-5">
                    <Form
                        columns
                        reset
                        submit={t('portal.make')}
                        values={Object.fromEntries(parts.map((part) => [`part_${part}`, true]))}
                        fields={[
                            {
                                name: 'project_id',
                                label: t('field.project'),
                                type: 'select',
                                options: projects.map((one) => ({ value: one.id, label: project(one) })),
                            },
                            { name: 'name', label: t('portal.name'), max: 120 },
                            { name: 'pin', label: t('portal.pin'), max: 8, hint: t('portal.pin_hint'), wide: true },
                            ...parts.map((part) => ({ name: `part_${part}`, label: label('portal.parts', part), type: 'check' as const })),
                        ]}
                        onSend={async (values) => {
                            setFresh(
                                await api<Portal>('POST', 'portals', {
                                    body: {
                                        project_id: values.project_id,
                                        name: values.name,
                                        pin: String(values.pin).replace(/[০-৯]/g, (digit) => String('০১২৩৪৫৬৭৮৯'.indexOf(digit))),
                                        parts: parts.filter((part) => values[`part_${part}`]),
                                    },
                                }),
                            );
                            again();
                        }}
                    />
                    {fresh && <Secret key={fresh.id} label={t('portal.ready')} value={fresh.url} />}
                </div>
            )}
        </>
    );
}

interface Key {
    id: string;
    name: string;
    hint: string;
    can_write: boolean;
    used_at: string | null;
    token?: string;
}

function Keys() {
    const { t, time } = useText();
    const { access } = usePage<Shared>().props.company!;
    const { data, problem, again } = useLoad(() => api<{ keys: Key[] }>('GET', 'keys'), []);
    const [fresh, setFresh] = useState<Key | null>(null);

    return (
        <>
            {problem && <Notice tone="stop">{problem}</Notice>}
            {data && data.keys.length > 0 && (
                <ul className="sheet mb-4 divide-y divide-line">
                    {data.keys.map((one) => (
                        <li key={one.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                            <span className="min-w-0 flex-1 basis-60">
                                <span className="font-medium">{one.name}</span> <code className="text-sm">…{one.hint}</code>
                                <span className="block text-sm text-soft">
                                    {t(one.can_write ? 'keys.writes' : 'keys.reads')}
                                    {one.used_at && `, ${t('keys.used', { time: time(one.used_at) })}`}
                                </span>
                            </span>
                            <Sure
                                label={t('keys.remove')}
                                question={t('keys.remove_sure', { name: one.name })}
                                onYes={async () => {
                                    await api('DELETE', `keys/${one.id}`);
                                    again();
                                }}
                            />
                        </li>
                    ))}
                </ul>
            )}
            {access.parts.api && (
                <div className="sheet p-5">
                    <Form
                        reset
                        submit={t('keys.make')}
                        fields={[
                            { name: 'name', label: t('keys.name'), max: 120, hint: t('keys.name_hint') },
                            { name: 'can_write', label: t('keys.may_write'), type: 'check' },
                        ]}
                        onSend={async (values) => {
                            setFresh(await api<Key>('POST', 'keys', { body: values }));
                            again();
                        }}
                    />
                    {fresh?.token && <Secret key={fresh.id} label={t('keys.ready')} value={fresh.token} />}
                </div>
            )}
        </>
    );
}

interface Hook {
    id: string;
    url: string;
    events: string[];
    active: boolean;
    last_status: number | null;
    last_at: string | null;
    secret?: string;
}

function Hooks() {
    const { t, label, time, num } = useText();
    const { access } = usePage<Shared>().props.company!;
    const { data, problem, again } = useLoad(() => api<{ webhooks: Hook[]; events: string[] }>('GET', 'webhooks'), []);
    const [fresh, setFresh] = useState<Hook | null>(null);
    const { act, busy, problem: wrong } = useAct();

    return (
        <>
            {(problem ?? wrong) && <Notice tone="stop">{problem ?? wrong}</Notice>}
            {data && data.webhooks.length > 0 && (
                <ul className="sheet mb-4 divide-y divide-line">
                    {data.webhooks.map((one) => (
                        <li key={one.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                            <span className="min-w-0 flex-1 basis-60">
                                <span className="font-medium wrap-anywhere">{one.url}</span>
                                <span className="block text-sm text-soft">
                                    {one.events.map((event) => label('hooks.events', event)).join(', ')}
                                </span>
                                {one.last_at && (
                                    <span className="block text-sm text-soft">
                                        {t('hooks.last', { time: time(one.last_at), answer: one.last_status ? num(one.last_status) : '—' })}
                                    </span>
                                )}
                            </span>
                            {access.parts.api && (
                                <Button
                                    look="plain"
                                    disabled={busy !== null}
                                    onClick={() =>
                                        void act('switch', () =>
                                            api('PATCH', `webhooks/${one.id}`, { body: { active: !one.active } }),
                                        ).then(again)
                                    }
                                >
                                    {t(one.active ? 'hooks.stop' : 'hooks.start')}
                                </Button>
                            )}
                            <Sure
                                label={t('common.delete')}
                                question={t('hooks.remove_sure')}
                                onYes={async () => {
                                    await api('DELETE', `webhooks/${one.id}`);
                                    again();
                                }}
                            />
                        </li>
                    ))}
                </ul>
            )}
            {access.parts.api && data && (
                <div className="sheet p-5">
                    <Form
                        reset
                        submit={t('hooks.make')}
                        values={Object.fromEntries(data.events.map((event) => [event, true]))}
                        fields={[
                            { name: 'url', label: t('hooks.url'), max: 500, hint: t('hooks.url_hint') },
                            ...data.events.map((event) => ({ name: event, label: label('hooks.events', event), type: 'check' as const })),
                        ]}
                        onSend={async (values) => {
                            setFresh(
                                await api<Hook>('POST', 'webhooks', {
                                    body: { url: values.url, events: data.events.filter((event) => values[event]) },
                                }),
                            );
                            again();
                        }}
                    />
                    {fresh?.secret && <Secret key={fresh.id} label={t('hooks.ready')} value={fresh.secret} />}
                </div>
            )}
        </>
    );
}
