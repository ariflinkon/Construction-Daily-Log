import { Head, router, usePage } from '@inertiajs/react';
import { BarChart3, CalendarRange, HardHat } from 'lucide-react';
import { FigureView } from '@/components/figure';
import { ButtonLink, Empty, Section, Title } from '@/components/ui';
import { Shelves } from '@/components/works';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Area, Figure, FigureName } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    figure: Figure | null;
    areas: Area[];
    figures: FigureName[];
    projects: ProjectName[];
}

/** The whole company at a glance, and the way to every book and report. */
export default function Overview({ figure, areas, figures, projects }: Props) {
    const { t, project } = useText();
    const { rights } = usePage<Shared>().props.company!;
    const home = figures.filter((one) => one.group === 'home' && !['overview', 'project'].includes(one.name) && one.open);

    return (
        <>
            <Head title={t('nav.overview')} />
            <Title
                actions={
                    projects.length > 0 && (
                        <label>
                            <span className="sr-only">{t('works.open_project')}</span>
                            <select className="field" value="" onChange={(event) => router.visit(to(`/projects/${event.target.value}`))}>
                                <option value="">{t('works.open_project')}</option>
                                {projects.map((one) => (
                                    <option key={one.id} value={one.id}>
                                        {project(one)}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )
                }
            >
                {t('nav.overview')}
            </Title>
            {projects.length === 0 && (
                <div className="mb-8">
                    <Empty
                        title={t('today.no_projects')}
                        action={rights['projects.write'] && <ButtonLink href={to('/projects')}>{t('projects.add')}</ButtonLink>}
                    />
                </div>
            )}
            {figure && projects.length > 0 && <FigureView figure={figure} />}
            <div className="my-8 flex flex-wrap gap-2">
                <ButtonLink look="plain" href={to('/schedule')}>
                    <CalendarRange className="size-5" aria-hidden />
                    {t('schedule.title')}
                </ButtonLink>
                {rights['people.write'] && (
                    <ButtonLink look="plain" href={to('/attendance')}>
                        <HardHat className="size-5" aria-hidden />
                        {t('attendance.title')}
                    </ButtonLink>
                )}
                {home.map((one) => (
                    <ButtonLink key={one.name} look="plain" href={to(`/figures/${one.name}`)}>
                        <BarChart3 className="size-5" aria-hidden />
                        {one.title}
                    </ButtonLink>
                ))}
            </div>
            <Section title={t('works.shelves')} note={t('works.shelves_note')}>
                <Shelves areas={areas} figures={figures} />
            </Section>
        </>
    );
}
