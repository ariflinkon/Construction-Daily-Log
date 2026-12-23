import { Head, router, usePage } from '@inertiajs/react';
import { bookRows, Group, reportRows, Rows, toolRows } from '@/components/menu';
import { Title } from '@/components/ui';
import { ProjectSelect } from '@/components/works';
import { useText } from '@/lib/i18n';
import { useMenu } from '@/lib/menu';
import { to } from '@/lib/path';
import { type Area, type FigureName, query } from '@/lib/works';
import type { ProjectName, Shared } from '@/types';

interface Props {
    one: Area;
    figures: FigureName[];
    projects: ProjectName[];
    project: string | null;
}

/** One subject of the work: its tools, its books and its reports. */
export default function AreaPage({ one, figures, projects, project }: Props) {
    const { t } = useText();
    const { access } = usePage<Shared>().props.company!;
    const writable = !['read_only', 'suspended'].includes(access.state);
    const here = project ?? undefined;
    const tools = toolRows(useMenu().tools(one.area), here);
    const books = bookRows(one, writable, here);
    const reports = reportRows(figures, here);

    return (
        <>
            <Head title={one.label} />
            <Title
                actions={
                    projects.length > 1 && (
                        <ProjectSelect
                            projects={projects}
                            value={project ?? ''}
                            all={t('works.all_projects')}
                            onChange={(id) => router.visit(to(`/areas/${one.area}${query({ project_id: id })}`))}
                        />
                    )
                }
            >
                {one.label}
            </Title>
            {tools.length > 0 && (
                <Group title={t('menu.tools')}>
                    <Rows rows={tools} />
                </Group>
            )}
            {books.length > 0 && (
                <Group title={t('menu.books')}>
                    <Rows rows={books} />
                </Group>
            )}
            {reports.length > 0 && (
                <Group title={t('menu.reports')}>
                    <Rows rows={reports} />
                </Group>
            )}
        </>
    );
}
