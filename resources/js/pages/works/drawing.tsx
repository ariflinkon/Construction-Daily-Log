import { Head, Link, usePage } from '@inertiajs/react';
import type { PDFDocumentProxy } from 'pdfjs-dist';
import { ArrowLeft, ArrowRight, ZoomIn, ZoomOut } from 'lucide-react';
import { type MouseEvent, useEffect, useRef, useState } from 'react';
import { RecordForm, type Start } from '@/components/record-form';
import { Button, ButtonLink, Dialog, Notice, Section, Title, Waiting } from '@/components/ui';
import { RecordRow, StatusTag } from '@/components/works';
import { refresh } from '@/lib/act';
import { today, useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import { drawPage, openPdf } from '@/lib/pdf';
import { query, type Rec, type RecordLine } from '@/lib/works';
import { Papers } from '@/pages/works/record';
import type { Shared } from '@/types';

/** A drawing with the snags on it, each at its own place. */
export default function Drawing({ record: first, pins }: { record: Rec; pins: RecordLine[] }) {
    const { t, num } = useText();
    const { access, rights } = usePage<Shared>().props.company!;
    const [record, setRecord] = useState(first);
    const [chosen, setChosen] = useState<string | null>(null);
    const [adding, setAdding] = useState(false);
    const [spot, setSpot] = useState<Partial<Start> | null>(null);
    useEffect(() => setRecord(first), [first]);
    const closed = ['read_only', 'suspended'].includes(access.state);
    const mayPin = access.parts.pins && access.parts.snag && rights['site.write'] && !closed && record.project !== null;
    const file = record.files.find((one) => one.id === chosen) ?? record.files[0];

    return (
        <>
            <Head title={record.title} />
            <p className="mb-2 text-sm">
                <Link className="link" href={to(`/books/drawing${query({ project_id: record.project?.id })}`)}>
                    {t('drawing.all')}
                </Link>
                {record.project && ` · ${record.project.name}`}
            </p>
            <Title
                note={
                    <span className="flex flex-wrap items-center gap-2">
                        {num(record.number)} <StatusTag record={record} />
                    </span>
                }
                actions={
                    <>
                        <ButtonLink look="plain" href={to(`/records/${record.id}`)}>
                            {t('drawing.details')}
                        </ButtonLink>
                        {rights['plan.write'] && !closed && (
                            <ButtonLink
                                look="plain"
                                href={to(`/books/drawing${query({ project_id: record.project?.id, from_id: record.id })}`)}
                            >
                                {t('works.new_revision')}
                            </ButtonLink>
                        )}
                    </>
                }
            >
                {record.title}
            </Title>
            {record.status === 'old' && (
                <Notice tone="stop" className="mb-5">
                    {t('drawing.old')}
                </Notice>
            )}
            {file && (
                <>
                    {record.files.length > 1 && (
                        <label className="mb-3 block max-w-sm">
                            <span className="sr-only">{t('works.files')}</span>
                            <select className="field" value={file.id} onChange={(event) => setChosen(event.target.value)}>
                                {record.files.map((one) => (
                                    <option key={one.id} value={one.id}>
                                        {one.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                    )}
                    {mayPin && (
                        <div className="mb-3 flex flex-wrap items-center gap-3">
                            <Button look={adding ? 'main' : 'plain'} aria-pressed={adding} onClick={() => setAdding((old) => !old)}>
                                {t('drawing.pin')}
                            </Button>
                            {adding && <p className="text-soft">{t('drawing.pin_note')}</p>}
                        </div>
                    )}
                    <Sheet
                        key={file.id}
                        url={to(`/api/v1/record-files/${file.id}`)}
                        pdf={file.mime === 'application/pdf'}
                        // The places belong to the first file. On another one they would point at nothing.
                        pins={file.id === record.files[0].id ? pins : []}
                        onPick={
                            adding && file.id === record.files[0].id
                                ? (x, y) =>
                                      setSpot({
                                          data: { type: 'snag', drawing: record.id, x, y, date: today() },
                                          lines: {},
                                          refs: { [record.id]: { title: record.title, kind: 'drawing' } },
                                      })
                                : undefined
                        }
                    />
                </>
            )}
            {record.files.length === 0 && <Notice className="mb-5">{t('drawing.no_file')}</Notice>}
            <div className="mt-8">
                <Papers record={record} closed={closed} onChange={setRecord} />
            </div>
            {pins.length > 0 && (
                <Section title={t('drawing.pins', { n: pins.length })}>
                    <ul className="sheet divide-y divide-line overflow-hidden">
                        {pins.map((one) => (
                            <RecordRow key={one.id} record={one} extra={one.data.place as string} />
                        ))}
                    </ul>
                </Section>
            )}
            <Dialog title={t('drawing.pin')} open={spot !== null} onClose={() => setSpot(null)}>
                {spot && (
                    <RecordForm
                        kind="snag"
                        projects={[]}
                        project={record.project!.id}
                        start={spot}
                        onDone={() => {
                            setSpot(null);
                            setAdding(false);
                            void refresh('pins');
                        }}
                    />
                )}
            </Dialog>
        </>
    );
}

function Sheet({
    url,
    pdf: isPdf,
    pins,
    onPick,
}: {
    url: string;
    pdf: boolean;
    pins: RecordLine[];
    onPick?: (x: number, y: number) => void;
}) {
    const { t, num } = useText();
    const canvas = useRef<HTMLCanvasElement>(null);
    const [pdf, setPdf] = useState<PDFDocumentProxy | null>(null);
    const [page, setPage] = useState(1);
    const [zoom, setZoom] = useState(1);
    const [state, setState] = useState<'loading' | 'ready' | 'failed'>(isPdf ? 'loading' : 'ready');
    useEffect(() => {
        if (!isPdf) {
            return;
        }
        let gone = false;
        const file = openPdf(url);
        file.then(
            (answer) => !gone && setPdf(answer),
            () => !gone && setState('failed'),
        );

        return () => {
            gone = true;
            void file.then((answer) => answer.loadingTask.destroy()).catch(() => undefined);
        };
    }, [url, isPdf]);
    useEffect(() => {
        if (pdf && canvas.current) {
            let gone = false;
            setState('loading');
            drawPage(pdf, page, canvas.current, 2400).then(
                () => !gone && setState('ready'),
                () => !gone && setState('failed'),
            );

            return () => {
                gone = true;
            };
        }
    }, [pdf, page]);
    const pick = (event: MouseEvent<HTMLDivElement>) => {
        if (onPick && page === 1 && state === 'ready') {
            const box = event.currentTarget.getBoundingClientRect();
            onPick(
                Number(((event.clientX - box.left) / box.width).toFixed(5)),
                Number(((event.clientY - box.top) / box.height).toFixed(5)),
            );
        }
    };

    return (
        <div>
            <div className="mb-2 flex flex-wrap items-center gap-1">
                <Button
                    look="quiet"
                    aria-label={t('drawing.smaller')}
                    disabled={zoom <= 1}
                    onClick={() => setZoom((old) => Math.max(1, old - 0.5))}
                >
                    <ZoomOut className="size-5" aria-hidden />
                </Button>
                <Button look="quiet" aria-label={t('drawing.larger')} disabled={zoom >= 5} onClick={() => setZoom((old) => old + 0.5)}>
                    <ZoomIn className="size-5" aria-hidden />
                </Button>
                {pdf && pdf.numPages > 1 && (
                    <>
                        <Button look="quiet" aria-label={t('drawing.before')} disabled={page === 1} onClick={() => setPage(page - 1)}>
                            <ArrowLeft className="size-5" aria-hidden />
                        </Button>
                        <span>{t('drawing.page', { n: num(page), all: num(pdf.numPages) })}</span>
                        <Button
                            look="quiet"
                            aria-label={t('drawing.after')}
                            disabled={page === pdf.numPages}
                            onClick={() => setPage(page + 1)}
                        >
                            <ArrowRight className="size-5" aria-hidden />
                        </Button>
                    </>
                )}
            </div>
            {state === 'loading' && <Waiting>{t('drawing.opening')}</Waiting>}
            {state === 'failed' && (
                <Notice tone="gap">
                    {t('drawing.failed')}{' '}
                    <a className="link" href={url} target="_blank" rel="noreferrer">
                        {t('drawing.open_file')}
                    </a>
                </Notice>
            )}
            <div
                className={`sheet max-h-[75vh] overflow-auto ${state === 'failed' ? 'hidden' : ''}`}
                tabIndex={0}
                role="group"
                aria-label={t('drawing.sheet')}
            >
                {/* The same thing can be done from the list of snags without a mouse. */}
                <div
                    className={`relative ${onPick && page === 1 ? 'cursor-crosshair' : ''}`}
                    style={{ width: `${zoom * 100}%` }}
                    onClick={pick}
                >
                    {isPdf ? <canvas ref={canvas} className="block w-full bg-white" /> : <img src={url} alt="" className="block w-full" />}
                    {page === 1 &&
                        state === 'ready' &&
                        pins
                            .filter((one) => typeof one.data.x === 'number' && typeof one.data.y === 'number')
                            .map((one) => (
                                <Link
                                    key={one.id}
                                    href={to(`/records/${one.id}`)}
                                    onClick={(event) => event.stopPropagation()}
                                    title={one.title}
                                    aria-label={one.title}
                                    style={{ left: `${Number(one.data.x) * 100}%`, top: `${Number(one.data.y) * 100}%` }}
                                    className={`absolute grid size-8 -translate-y-full place-items-center rounded-full rounded-bl-none border-2 border-white text-xs font-bold text-white shadow ${one.status === 'closed' ? 'bg-[#0f7f5f]' : 'bg-[#b42318]'}`}
                                >
                                    {num(Number(one.number.split('-')[1]))}
                                </Link>
                            ))}
                </div>
            </div>
        </div>
    );
}
