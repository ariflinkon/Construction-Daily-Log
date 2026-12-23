import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { photoFile } from '@/components/media';
import { Button, ButtonLink, Empty, Notice, Title, Waiting } from '@/components/ui';
import { PlanTag, ProjectSelect } from '@/components/works';
import { useAct } from '@/lib/act';
import { api } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { query, useLoad } from '@/lib/works';
import type { Photo, ProjectName, Shared } from '@/types';

type Dated = Photo & { date: string };
interface Page {
    items: Dated[];
    next_cursor: string | null;
}

const CATEGORIES = ['progress', 'material', 'equipment', 'issue', 'safety', 'other'] as const;

/** All photos of a site by day, and two of them on top of each other. */
export default function Timeline({ projects, project: asked }: { projects: ProjectName[]; project: string | null }) {
    const { t, date, locale, label } = useText();
    const { access } = usePage<Shared>().props.company!;
    const [project, setProject] = useState(projects.find((one) => one.id === asked)?.id ?? projects[0]?.id ?? '');
    const [category, setCategory] = useState('');
    const [from, setFrom] = useState('');
    const [until, setUntil] = useState('');
    const [picked, setPicked] = useState<Dated[]>([]);
    const [more, setMore] = useState<Page | null>(null);
    const { act, busy } = useAct();
    const which = query({ project_id: project, from, to: until, category });
    const open = access.parts.timeline;
    const { data, problem } = useLoad<Page | null>(
        () => (open && project !== '' ? api<Page>('GET', `timeline${which}`) : Promise.resolve(null)),
        [which, open],
    );
    useEffect(() => setMore(null), [data]);
    const photos = [...(data?.items ?? []), ...(more?.items ?? [])];
    const next = more ? more.next_cursor : data?.next_cursor;
    const days = [...new Set(photos.map((one) => one.date))];
    const caption = (one: Dated) => (locale === 'en' ? (one.caption_en ?? one.caption_bn) : (one.caption_bn ?? one.caption_en));
    const pick = (one: Dated) =>
        setPicked((old) =>
            old.some((photo) => photo.id === one.id) ? old.filter((photo) => photo.id !== one.id) : [...old.slice(-1), one],
        );
    const pair = picked.length === 2 ? [...picked].sort((a, b) => a.date.localeCompare(b.date)) : null;

    return (
        <>
            <Head title={t('timeline.title')} />
            <Title note={t('timeline.note')}>{t('timeline.title')}</Title>
            {!open ? (
                <Notice>
                    {t('works.not_in_plan')} <PlanTag plan="pro" />{' '}
                    <ButtonLink look="quiet" href={to('/plan')}>
                        {t('access.see_plan')}
                    </ButtonLink>
                </Notice>
            ) : (
                <>
                    <div className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-4">
                        <ProjectSelect
                            projects={projects}
                            value={project}
                            onChange={(id) => {
                                setProject(id);
                                setPicked([]);
                                router.replace({
                                    url: to(`/timeline${query({ project_id: id })}`),
                                    preserveState: true,
                                    preserveScroll: true,
                                });
                            }}
                        />
                        <label>
                            <span className="mb-1 block font-medium">{t('photo.category')}</span>
                            <select className="field" value={category} onChange={(event) => setCategory(event.target.value)}>
                                <option value="">{t('works.all')}</option>
                                {CATEGORIES.map((one) => (
                                    <option key={one} value={one}>
                                        {label('photo_categories', one)}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            <span className="mb-1 block font-medium">{t('field.from')}</span>
                            <input type="date" className="field" value={from} onChange={(event) => setFrom(event.target.value)} />
                        </label>
                        <label>
                            <span className="mb-1 block font-medium">{t('field.to')}</span>
                            <input type="date" className="field" value={until} onChange={(event) => setUntil(event.target.value)} />
                        </label>
                    </div>
                    {pair && <Compare before={pair[0]} after={pair[1]} />}
                    {problem ? (
                        <Notice tone="stop">{problem}</Notice>
                    ) : !data && project !== '' ? (
                        <Waiting>{t('common.loading')}</Waiting>
                    ) : photos.length === 0 ? (
                        <Empty title={t('timeline.none')}>{t('timeline.none_note')}</Empty>
                    ) : (
                        <>
                            {!pair && <p className="mb-4 text-soft">{t('timeline.pick')}</p>}
                            {days.map((day) => (
                                <section key={day} className="mb-6">
                                    <h2 className="mb-2 text-lg">{date(day)}</h2>
                                    <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                                        {photos
                                            .filter((one) => one.date === day)
                                            .map((one) => (
                                                <li key={one.id}>
                                                    <button
                                                        type="button"
                                                        aria-pressed={picked.some((photo) => photo.id === one.id)}
                                                        onClick={() => pick(one)}
                                                        className="sheet block h-full w-full overflow-hidden text-left aria-pressed:outline-3 aria-pressed:outline-teal"
                                                    >
                                                        <img
                                                            src={photoFile(one, true)}
                                                            alt=""
                                                            loading="lazy"
                                                            className="aspect-4/3 w-full bg-sunk object-cover"
                                                        />
                                                        <span className="line-clamp-2 p-2 text-sm wrap-anywhere">
                                                            {caption(one) ?? t('timeline.no_caption')}
                                                        </span>
                                                    </button>
                                                </li>
                                            ))}
                                    </ul>
                                </section>
                            ))}
                            {next && (
                                <Button
                                    look="plain"
                                    disabled={busy !== null}
                                    onClick={() =>
                                        void act('more', () =>
                                            api<Page>('GET', `timeline${which}&cursor=${encodeURIComponent(next)}`),
                                        ).then(
                                            (answer) =>
                                                answer &&
                                                setMore((old) => ({
                                                    items: [...(old?.items ?? []), ...answer.items],
                                                    next_cursor: answer.next_cursor,
                                                })),
                                        )
                                    }
                                >
                                    {t('works.more')}
                                </Button>
                            )}
                        </>
                    )}
                </>
            )}
        </>
    );
}

function Compare({ before, after }: { before: Dated; after: Dated }) {
    const { t, date } = useText();
    const [part, setPart] = useState(50);

    return (
        <section className="sheet mb-8 p-4">
            <h2 className="mb-3 text-lg">{t('timeline.compare')}</h2>
            <div className="relative mx-auto aspect-4/3 max-w-3xl overflow-hidden rounded-xl bg-sunk">
                <img
                    src={photoFile(after)}
                    alt={t('timeline.after', { date: date(after.date) })}
                    className="absolute inset-0 size-full object-cover"
                />
                <img
                    src={photoFile(before)}
                    alt={t('timeline.before', { date: date(before.date) })}
                    className="absolute inset-0 size-full object-cover"
                    style={{ clipPath: `inset(0 ${100 - part}% 0 0)` }}
                />
                <span aria-hidden className="absolute inset-y-0 w-0.5 bg-white shadow" style={{ left: `${part}%` }} />
                <span className="absolute bottom-2 left-2 rounded-full bg-black/65 px-3 py-0.5 text-sm text-white">
                    {date(before.date)}
                </span>
                <span className="absolute right-2 bottom-2 rounded-full bg-black/65 px-3 py-0.5 text-sm text-white">
                    {date(after.date)}
                </span>
            </div>
            <label className="mx-auto mt-3 block max-w-3xl">
                <span className="sr-only">{t('timeline.slide')}</span>
                <input
                    type="range"
                    min={0}
                    max={100}
                    value={part}
                    onChange={(event) => setPart(Number(event.target.value))}
                    className="w-full accent-teal"
                />
            </label>
        </section>
    );
}
