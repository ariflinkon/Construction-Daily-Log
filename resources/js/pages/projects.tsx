import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { type Field, Form } from '@/components/form';
import { Button, Dialog, Empty, Section, Tag, Title } from '@/components/ui';
import { refresh, useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import type { Member, Project, Shared } from '@/types';

export default function Projects({ projects, people }: { projects: Project[]; people: Member[] }) {
    const { t, project, num } = useText();
    const { company } = usePage<Shared>().props;
    const [open, setOpen] = useState<string | null>(null);
    const canChange = company!.rights['projects.write'] && !['read_only', 'suspended'].includes(company!.access.state);
    const { limit, used } = company!.access.usage.projects;
    const current = projects.find((item) => item.id === open);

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
                                    {project(item)} {item.status === 'archived' && <Tag>{t('projects.archived')}</Tag>}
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
                {open !== null && <Edit project={current ?? null} people={people} onDone={() => setOpen(null)} />}
            </Dialog>
        </>
    );
}

function Edit({ project, people, onDone }: { project: Project | null; people: Member[]; onDone: () => void }) {
    const { t } = useText();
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
                values={project ? { ...project, glossary_terms: project.glossary_terms.join(', ') } : {}}
                submit={t(project ? 'common.save' : 'projects.add')}
                onSend={async (values) => {
                    const words = String(values.glossary_terms ?? '')
                        .split(/[,\n،]/)
                        .map((word) => word.trim())
                        .filter(Boolean);
                    const body = { ...values, glossary_terms: hears ? words : (project?.glossary_terms ?? []) };
                    if (project) {
                        await api('PATCH', `projects/${project.id}`, { body: { ...body, lock_version: project.lock_version } });
                    } else {
                        await api('POST', 'projects', { key, body });
                    }
                    await refresh('projects', 'company');
                    onDone();
                }}
            />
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
