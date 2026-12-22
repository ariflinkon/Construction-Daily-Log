import { Head, Link, router, usePage } from '@inertiajs/react';
import { MapPin } from 'lucide-react';
import { useEffect, useState } from 'react';
import { type Field, Form } from '@/components/form';
import { Button, Dialog, Empty, Section, Tag, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api, ApiError } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { englishDigits } from '@/lib/numbers';
import { to } from '@/lib/path';
import { query } from '@/lib/works';
import type { Member, Project, Shared } from '@/types';

/** A won tender comes with its facts in the address, from Tender Match Engine. A person sees them in the form before anything is made. */
const asked = (): Record<string, string> | null => {
    const given = new URLSearchParams(window.location.search);

    return given.get('new') === null
        ? null
        : Object.fromEntries(
              ['name_bn', 'name_en', 'client', 'location', 'starts_on', 'ends_on', 'tender', 'amount'].flatMap((name) => {
                  const value = given
                      .get(name)
                      ?.trim()
                      .slice(0, name.startsWith('name') ? 200 : 400);

                  return value ? [[name, value]] : [];
              }),
          );
};

export default function Projects({ projects, people }: { projects: Project[]; people: Member[] }) {
    const { t, project, num } = useText();
    const { company } = usePage<Shared>().props;
    const [tender] = useState(asked);
    const [open, setOpen] = useState<string | null>(null);
    const canChange = company!.rights['projects.write'] && !['read_only', 'suspended'].includes(company!.access.state);
    const { limit, used } = company!.access.usage.projects;
    const current = projects.find((item) => item.id === open);
    useEffect(() => {
        if (tender && canChange) {
            setOpen('new');
        }
    }, [tender, canChange]);

    return (
        <>
            <Head title={t('nav.projects')} />
            <Title
                note={limit === null ? undefined : t('projects.used', { used, limit })}
                actions={canChange && <Button onClick={() => setOpen('new')}>{t('projects.add')}</Button>}
            >
                {t('nav.projects')}
            </Title>
            {projects.length === 0 ? (
                <Empty title={t('today.no_projects')}>{t(canChange ? 'today.no_projects_owner' : 'today.no_projects_member')}</Empty>
            ) : (
                <ul className="sheet divide-y divide-line">
                    {projects.map((item) => (
                        <li key={item.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3">
                            <div className="min-w-0 flex-1 basis-60">
                                <p className="font-medium wrap-anywhere">
                                    <Link className="hover:underline" href={to(`/projects/${item.id}`)}>
                                        {project(item)}
                                    </Link>{' '}
                                    {item.status === 'archived' && <Tag>{t('projects.archived')}</Tag>}
                                </p>
                                <p className="text-sm wrap-anywhere text-soft">
                                    {[item.code, item.client, item.location].filter(Boolean).join(', ')}
                                </p>
                                {canChange && people.length > 0 && (
                                    <p className="text-sm text-soft">
                                        {t('projects.people_n', {
                                            n: num(item.member_ids.filter((id) => people.some((person) => person.id === id)).length),
                                        })}
                                    </p>
                                )}
                            </div>
                            {canChange && (
                                <Button look="plain" onClick={() => setOpen(item.id)}>
                                    {t('common.edit')}
                                    <span className="sr-only">: {project(item)}</span>
                                </Button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <Dialog title={t(open === 'new' ? 'projects.add' : 'projects.edit')} open={open !== null} onClose={() => setOpen(null)}>
                {open !== null && (
                    <Edit
                        project={current ?? null}
                        people={people}
                        tender={open === 'new' && company!.access.parts.tender ? tender : null}
                        onDone={() => setOpen(null)}
                    />
                )}
            </Dialog>
        </>
    );
}

function Edit({
    project,
    people,
    tender,
    onDone,
}: {
    project: Project | null;
    people: Member[];
    tender: Record<string, string> | null;
    onDone: () => void;
}) {
    const { t, num } = useText();
    const [place, setPlace] = useState(project?.latitude != null ? `${project.latitude}, ${project.longitude}` : '');
    const [finding, setFinding] = useState<'no' | 'busy' | 'failed'>('no');
    // The words are for the AI that hears recordings.
    const hears = usePage<Shared>().props.company!.access.ai === 'full';
    const { act, busy, problem } = useAct();
    const [chosen, setChosen] = useState(project?.member_ids ?? []);
    const [key] = useState(() => crypto.randomUUID());
    const fields: Field[] = [
        { name: 'name_bn', label: t('projects.name_bn'), max: 200, wide: true },
        { name: 'name_en', label: t('projects.name_en'), max: 200, optional: true, wide: true, hint: t('projects.name_en_hint') },
        { name: 'code', label: t('projects.code'), max: 20, optional: project === null, hint: t('projects.code_hint') },
        { name: 'client', label: t('projects.client'), max: 200, optional: true },
        { name: 'consultant', label: t('projects.consultant'), max: 200, optional: true },
        { name: 'location', label: t('projects.location'), max: 400, optional: true },
        { name: 'starts_on', label: t('projects.starts'), type: 'date', optional: true },
        { name: 'ends_on', label: t('projects.ends'), type: 'date', optional: true },
        ...(hears
            ? [
                  {
                      name: 'glossary_terms',
                      label: t('projects.words'),
                      type: 'textarea' as const,
                      optional: true,
                      hint: t('projects.words_hint'),
                  },
              ]
            : []),
    ];

    return (
        <div className="grid gap-6">
            <Form
                columns
                fields={fields}
                values={project ? { ...project, glossary_terms: project.glossary_terms.join(', ') } : (tender ?? {})}
                submit={t(project ? 'common.save' : 'projects.add')}
                onSend={async (values) => {
                    const words = String(values.glossary_terms ?? '')
                        .split(/[,\n،]/)
                        .map((word) => word.trim())
                        .filter(Boolean);
                    const point = readPlace(place);
                    if (point === undefined) {
                        throw new ApiError('PLACE', 422, '', '', { fields: { place: [t('projects.place_wrong')] } });
                    }
                    const body = { ...values, ...point, glossary_terms: hears ? words : (project?.glossary_terms ?? []) };
                    if (project) {
                        await api('PATCH', `projects/${project.id}`, { body: { ...body, lock_version: project.lock_version } });
                    } else {
                        const made = await api<Project>('POST', 'projects', { key, body });
                        if (tender) {
                            router.visit(
                                to(
                                    `/books/contract${query({ project_id: made.id, new: '1', tender: tender.tender, amount: tender.amount })}`,
                                ),
                            );

                            return;
                        }
                    }
                    await refresh('projects', 'company');
                    onDone();
                }}
            >
                <div>
                    <label htmlFor="project-place" className="mb-1 block font-medium">
                        {t('projects.place')} <span className="font-normal text-soft">({t('common.optional')})</span>
                    </label>
                    <span className="flex gap-1.5">
                        <input
                            id="project-place"
                            className="field"
                            inputMode="decimal"
                            placeholder={num('23.8103, 90.4125')}
                            value={place}
                            onChange={(event) => setPlace(event.target.value)}
                        />
                        <Button
                            look="plain"
                            className="shrink-0"
                            disabled={finding === 'busy'}
                            onClick={() => {
                                setFinding('busy');
                                navigator.geolocation.getCurrentPosition(
                                    ({ coords }) => {
                                        setPlace(`${coords.latitude.toFixed(6)}, ${coords.longitude.toFixed(6)}`);
                                        setFinding('no');
                                    },
                                    () => setFinding('failed'),
                                    { enableHighAccuracy: true, timeout: 12_000 },
                                );
                            }}
                        >
                            <MapPin className="size-5" aria-hidden />
                            {t(finding === 'busy' ? 'checkin.finding' : 'projects.i_am_here')}
                        </Button>
                    </span>
                    <p className={`mt-1 text-sm ${finding === 'failed' ? 'font-medium text-stop' : 'text-soft'}`}>
                        {t(finding === 'failed' ? 'projects.place_failed' : 'projects.place_note')}
                    </p>
                </div>
            </Form>
            {project && people.length > 0 && (
                <Section title={t('projects.people')} note={t('projects.people_note')}>
                    <ul>
                        {people.map((person) => (
                            <li key={person.id}>
                                <label className="flex min-h-11 cursor-pointer items-center gap-3">
                                    <input
                                        type="checkbox"
                                        className="size-5 accent-teal"
                                        checked={chosen.includes(person.id)}
                                        onChange={(event) =>
                                            setChosen((old) =>
                                                event.target.checked ? [...old, person.id] : old.filter((id) => id !== person.id),
                                            )
                                        }
                                    />
                                    {person.name} <span className="text-soft">{t(`role.${person.role}`)}</span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    <Button
                        look="plain"
                        className="mt-2"
                        disabled={busy !== null}
                        onClick={() =>
                            void act('people', async () => {
                                await api('PUT', `projects/${project.id}/members`, { body: { member_ids: chosen } });
                                await refresh('projects');
                                onDone();
                            })
                        }
                    >
                        {t('projects.people_save')}
                    </Button>
                </Section>
            )}
            {problem && (
                <p role="alert" className="font-medium text-stop">
                    {problem}
                </p>
            )}
            {project && (
                <div className="border-t border-line pt-4">
                    <p className="mb-2 text-soft">{t(project.status === 'active' ? 'projects.archive_note' : 'projects.reopen_note')}</p>
                    <Button
                        look="plain"
                        disabled={busy !== null}
                        onClick={() =>
                            void act('status', async () => {
                                await api('PATCH', `projects/${project.id}`, {
                                    body: {
                                        status: project.status === 'active' ? 'archived' : 'active',
                                        lock_version: project.lock_version,
                                    },
                                });
                                await refresh('projects', 'company');
                                onDone();
                            })
                        }
                    >
                        {t(project.status === 'active' ? 'projects.archive' : 'projects.reopen')}
                    </Button>
                </div>
            )}
        </div>
    );
}

/** "23.81, 90.41" as a phone or a map writes it. Undefined when it is something else. */
export function readPlace(text: string): { latitude: number | null; longitude: number | null } | undefined {
    const parts = englishDigits(text)
        .split(/[,\s]+/)
        .filter(Boolean)
        .map(Number);
    if (parts.length === 0) {
        return { latitude: null, longitude: null };
    }

    return parts.length === 2 && Math.abs(parts[0]) <= 90 && Math.abs(parts[1]) <= 180
        ? { latitude: parts[0], longitude: parts[1] }
        : undefined;
}
