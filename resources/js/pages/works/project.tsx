import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FigureView } from '@/components/figure';
import { Form } from '@/components/form';
import { ButtonLink, Button, Dialog, Facts, Section, Title } from '@/components/ui';
import { Shelves } from '@/components/works';
import { refresh } from '@/lib/act';
import { api } from '@/lib/api';
import { today, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { type Area, type Figure, type FigureName, query } from '@/lib/works';
import type { Project, Shared } from '@/types';

interface Props {
    project: Project;
    figure: Figure | null;
    areas: Area[];
    figures: FigureName[];
    templates: { value: string; label: string }[];
}

export default function ProjectPage({ project, figure, areas, figures, templates }: Props) {
    const { t, project: nameOf, date, num } = useText();
    const { rights, access } = usePage<Shared>().props.company!;
    const [open, setOpen] = useState(false);
    const [made, setMade] = useState<number | null>(null);
    const closed = ['read_only', 'suspended'].includes(access.state);
    const here = query({ project_id: project.id });

    return (
        <>
            <Head title={nameOf(project)} />
            <Title
                note={[num(project.code), project.location].filter(Boolean).join(' · ')}
                actions={
                    <>
                        <ButtonLink look="plain" href={to(`/schedule${here}`)}>
                            {t('schedule.title')}
                        </ButtonLink>
                        {access.parts.timeline && (
                            <ButtonLink look="plain" href={to(`/timeline${here}`)}>
                                {t('timeline.title')}
                            </ButtonLink>
                        )}
                        {rights['people.write'] && (
                            <ButtonLink look="plain" href={to(`/attendance${here}`)}>
                                {t('attendance.title')}
                            </ButtonLink>
                        )}
                    </>
                }
            >
                {nameOf(project)}
            </Title>
            {figure && <FigureView figure={{ ...figure, subtitle: null }} />}
            <div className="mb-8">
                <Facts
                    rows={[
                        [t('projects.client'), project.client],
                        [t('projects.consultant'), project.consultant],
                        [t('projects.starts'), project.starts_on && date(project.starts_on)],
                        [t('projects.ends'), project.ends_on && date(project.ends_on)],
                    ]}
                />
            </div>
            <Section title={t('works.shelves')}>
                <Shelves areas={areas} figures={figures.filter((one) => one.group !== 'home')} project={project.id} />
            </Section>
            {rights['plan.write'] && !closed && access.parts.templates && (
                <Section title={t('template.title')} note={t('template.note')}>
                    {made === null ? (
                        <Button look="plain" onClick={() => setOpen(true)}>
                            {t('template.choose')}
                        </Button>
                    ) : (
                        <p>
                            {t('template.made', { n: made })}{' '}
                            <ButtonLink look="plain" href={to(`/schedule${here}`)}>
                                {t('schedule.title')}
                            </ButtonLink>
                        </p>
                    )}
                </Section>
            )}
            {rights['plan.write'] && access.parts.handover && (
                <Section title={t('handover.title')} note={t('handover.note')}>
                    <ButtonLink look="plain" href={to(`/figures/handover${here}`)}>
                        {t('handover.see')}
                    </ButtonLink>
                </Section>
            )}
            <Dialog title={t('template.title')} open={open} onClose={() => setOpen(false)}>
                <Form
                    fields={[
                        { name: 'template', label: t('template.kind'), type: 'select', options: templates },
                        { name: 'starts', label: t('template.starts'), type: 'date', hint: t('template.starts_hint') },
                    ]}
                    values={{ starts: project.starts_on ?? today() }}
                    submit={t('template.apply')}
                    onSend={async (values) => {
                        const answer = await api<{ made: number }>('POST', `projects/${project.id}/template`, { body: values });
                        setMade(answer.made);
                        setOpen(false);
                        await refresh('figure');
                    }}
                />
            </Dialog>
        </>
    );
}
