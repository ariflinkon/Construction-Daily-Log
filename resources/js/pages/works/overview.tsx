import { Head, router, usePage } from '@inertiajs/react';
import { BarChart3 } from 'lucide-react';
import { FigureView } from '@/components/figure';
import { Tiles } from '@/components/menu';
import { ButtonLink, Empty, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { useMenu } from '@/lib/menu';
import { to } from '@/lib/path';
import type { Figure, FigureName } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    figure: Figure | null;
    figures: FigureName[];
    projects: ProjectName[];
}

/** The whole company at a glance. */
export default function Overview({ figure, figures, projects }: Props) {
    const { t, project } = useText();
    const { rights } = usePage<Shared>().props.company!;
    const menu = useMenu();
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
                {home.map((one) => (
                    <ButtonLink key={one.name} look="plain" href={to(`/figures/${one.name}`)}>
                        <BarChart3 className="size-5" aria-hidden />
                        {one.title}
                    </ButtonLink>
                ))}
            </div>
            <Section title={t('menu.work')}>
                <Tiles places={menu.subjects} />
            </Section>
        </>
    );
}
