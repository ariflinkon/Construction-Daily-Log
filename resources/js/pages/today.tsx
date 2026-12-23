import { Head, Link, usePage } from '@inertiajs/react';
import { Mic } from 'lucide-react';
import { useEffect } from 'react';
import { CheckIn } from '@/components/checkin';
import { LogList, Status } from '@/components/log';
import { Tiles } from '@/components/menu';
import { Todo } from '@/components/todo';
import { ButtonLink, Empty, Section, Title } from '@/components/ui';
import { useText } from '@/lib/i18n';
import { useMenu } from '@/lib/menu';
import { to } from '@/lib/path';
import type { LogLine, Project, Shared } from '@/types';

interface Props {
    today: string;
    projects: (Project & { logs: LogLine[] })[];
    pending: LogLine[];
    open: LogLine[];
}

export default function Today({ today, projects, pending, open }: Props) {
    const { t, date, project, num } = useText();
    const { company } = usePage<Shared>().props;
    const rights = company!.rights;
    const menu = useMenu();
    const canStart = rights['logs.write'] && !['read_only', 'suspended'].includes(company!.access.state);

    useEffect(() => {
        if (canStart) {
            // Recording has to work on the day the network does not.
            void navigator.serviceWorker?.ready.then((worker) => worker.active?.postMessage('keep'));
        }
    }, [canStart]);

    return (
        <>
            <Head title={t('nav.today')} />
            <Title note={date(today)}>{t('nav.today')}</Title>
            {canStart && projects.length > 0 && (
                <div className="mb-8 flex flex-wrap items-center gap-3">
                    <ButtonLink href={to('/logs/new')} className="min-h-16 w-full text-lg sm:w-auto sm:px-10">
                        <Mic className="size-6" aria-hidden />
                        {t('today.new_log')}
                    </ButtonLink>
                    <ButtonLink look="plain" href={to('/logs/new?no_work=1')} className="min-h-12 w-full sm:w-auto">
                        {t('today.no_work')}
                    </ButtonLink>
                </div>
            )}
            {/* The side of a computer shows these already. */}
            <div className="mb-8 lg:hidden">
                <h2 className="mb-3 text-xl">{t('menu.main')}</h2>
                <Tiles places={[menu.projects, ...menu.subjects, ...menu.last]} />
            </div>
            {pending.length > 0 && (
                <Section title={t('today.pending', { n: pending.length })}>
                    <LogList logs={pending} />
                </Section>
            )}
            <Todo />
            <CheckIn projects={projects} />
            <Section title={t('today.projects')}>
                {projects.length === 0 ? (
                    <Empty
                        title={t('today.no_projects')}
                        action={rights['projects.write'] && <ButtonLink href={to('/projects')}>{t('projects.add')}</ButtonLink>}
                    >
                        {t(rights['projects.write'] ? 'today.no_projects_owner' : 'today.no_projects_member')}
                    </Empty>
                ) : (
                    <ul className="sheet divide-y divide-line">
                        {projects.map((item) => (
                            <li key={item.id} className="px-4 py-3">
                                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                                    <span className="min-w-0 flex-1 basis-56">
                                        <Link href={to(`/projects/${item.id}`)} className="block font-medium wrap-anywhere hover:underline">
                                            {project(item)}
                                        </Link>
                                        <span className="text-sm text-soft">{item.code}</span>
                                    </span>
                                    {item.logs.length === 0 && (
                                        <>
                                            <span className="text-soft">{t('today.no_log')}</span>
                                            {canStart && (
                                                <Link
                                                    className="link inline-flex min-h-11 items-center"
                                                    href={to(`/logs/new?project=${item.id}`)}
                                                >
                                                    {t('today.start')}
                                                    <span className="sr-only">: {project(item)}</span>
                                                </Link>
                                            )}
                                        </>
                                    )}
                                    {item.logs.map((log) => (
                                        <Link
                                            key={log.id}
                                            href={to(`/logs/${log.id}`)}
                                            className="inline-flex min-h-11 items-center gap-2 rounded-lg px-1 hover:bg-sunk"
                                        >
                                            <span className="link">{t('log.number', { n: num(log.number) })}</span>
                                            <Status status={log.status} />
                                        </Link>
                                    ))}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Section>
            {open.length > 0 && (
                <Section title={t('today.open')} note={t('today.open_note')}>
                    <LogList logs={open} />
                </Section>
            )}
        </>
    );
}
