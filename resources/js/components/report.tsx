import { Download, MessageCircle, Share2 } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Sure } from '@/components/rows';
import { Button, ButtonAnchor, Dialog, Tag, Waiting } from '@/components/ui';
import { useAct } from '@/lib/act';
import { api, ApiError } from '@/lib/api';
import { useText } from '@/lib/i18n';
import { to } from '@/lib/path';
import type { Report, ShareLink } from '@/types';

/** Asks for a PDF and waits until it is built. Asks again when `name` changes. */
export function useBuiltReport(ask: () => Promise<Report>, name: string) {
    const { locale, t } = useText();
    const [report, setReport] = useState<Report | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [round, setRound] = useState(0);
    const fresh = useRef(ask);
    fresh.current = ask;

    useEffect(() => {
        let here = true;
        let timer: ReturnType<typeof setTimeout>;
        setReport(null);
        setProblem(null);
        const look = async (work: () => Promise<Report>, wait: number) => {
            try {
                const found = await work();
                if (!here) {
                    return;
                }
                if (found.status === 'failed') {
                    setProblem(t('report.failed'));
                } else {
                    setReport(found);
                    if (found.status !== 'ready') {
                        timer = setTimeout(
                            () => void look(() => api<Report>('GET', `reports/${found.id}`), Math.min(8000, wait * 1.4)),
                            wait,
                        );
                    }
                }
            } catch (error) {
                if (here) {
                    setProblem(error instanceof ApiError ? error.text(locale) : t('common.failed'));
                }
            }
        };
        void look(fresh.current, 1500);

        return () => {
            here = false;
            clearTimeout(timer);
        };
    }, [name, round, locale, t]);

    return { report, problem, again: useCallback(() => setRound((n) => n + 1), []), replace: setReport };
}

const fileOf = (report: Report): string => to(`/api/v1/reports/${report.id}/file`);

interface Props {
    report: Report;
    onChange: (report: Report) => void;
    canShare: boolean;
    /** Writes the message for WhatsApp, with the share address if there is one. */
    onMessage?: (link: string | null) => void;
    busy?: boolean;
}

export function ReportCard({ report, onChange, canShare, onMessage, busy }: Props) {
    const { t, bytes, amount } = useText();
    const [sharing, setSharing] = useState(false);
    const [link, setLink] = useState<string | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const phoneShares =
        typeof navigator.canShare === 'function' && navigator.canShare({ files: [new File([], 'a.pdf', { type: 'application/pdf' })] });

    // The phone's share sheet opens only right after a tap, so the file has to be here before it.
    useEffect(() => {
        if (!phoneShares) {
            return;
        }
        const stop = new AbortController();
        setFile(null);
        fetch(fileOf(report), { signal: stop.signal })
            .then(async (answer) =>
                answer.ok ? setFile(new File([await answer.blob()], report.file_name, { type: 'application/pdf' })) : undefined,
            )
            .catch(() => undefined);

        return () => stop.abort();
    }, [phoneShares, report.id]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <div className="grid gap-5">
            <section className="sheet px-4 py-4" aria-label={report.file_name}>
                <p className="font-medium wrap-anywhere">{report.file_name}</p>
                <p className="text-soft">
                    {t('report.pages', { n: amount(report.pages ?? 0) })}, {bytes(report.bytes ?? 0)}{' '}
                    {report.draft && <Tag tone="gap">{t('report.draft')}</Tag>}{' '}
                    {report.revoked_at && <Tag tone="stop">{t('report.revoked')}</Tag>}
                </p>
                {!report.translated && <p className="mt-2 text-gap">{t('report.not_translated')}</p>}
                <div className="mt-4 flex flex-wrap gap-2">
                    {file ? (
                        <Button onClick={() => void navigator.share({ files: [file], title: report.file_name }).catch(() => undefined)}>
                            <Share2 className="size-5" aria-hidden />
                            {t('report.send')}
                        </Button>
                    ) : null}
                    <ButtonAnchor look={file ? 'plain' : 'main'} href={`${fileOf(report)}?download=1`} download={report.file_name}>
                        <Download className="size-5" aria-hidden />
                        {t('report.download')}
                    </ButtonAnchor>
                    <ButtonAnchor look="plain" href={fileOf(report)} target="_blank" rel="noreferrer">
                        {t('report.open')}
                    </ButtonAnchor>
                    {onMessage && (
                        <Button look="plain" disabled={busy} onClick={() => onMessage(link)}>
                            <MessageCircle className="size-5" aria-hidden />
                            {t('whatsapp.title')}
                        </Button>
                    )}
                    {canShare && !report.revoked_at && (
                        <Button look="plain" onClick={() => setSharing(true)}>
                            {t('share.title')}
                        </Button>
                    )}
                </div>
            </section>
            <iframe src={fileOf(report)} title={report.file_name} className="sheet mb-8 hidden h-[80vh] w-full lg:block" />
            <Dialog title={t('share.title')} open={sharing} onClose={() => setSharing(false)}>
                <Links report={report} onLink={setLink} onRevoked={onChange} />
            </Dialog>
        </div>
    );
}

/** Addresses that open the report without an account, who has said they got it, and the way to stop them. */
function Links({
    report,
    onLink,
    onRevoked,
}: {
    report: Report;
    onLink: (url: string | null) => void;
    onRevoked: (report: Report) => void;
}) {
    const { t, date, time } = useText();
    const [links, setLinks] = useState<ShareLink[] | null>(null);
    const [days, setDays] = useState('30');
    const [copied, setCopied] = useState(false);
    const { act, busy, problem } = useAct();
    useEffect(() => {
        void act('load', () => api<{ share_links: ShareLink[] }>('GET', `reports/${report.id}/share-links`)).then((answer) =>
            setLinks(answer?.share_links ?? []),
        );
    }, [act, report.id]);
    const fresh = links?.find((link) => link.url && link.works);

    async function make() {
        const link = await act('make', () => api<ShareLink>('POST', `reports/${report.id}/share-links`, { body: { days: Number(days) } }));
        if (link) {
            setLinks((old) => [link, ...(old ?? [])]);
            onLink(link.url!);
        }
    }

    return (
        <div className="grid gap-4">
            <p className="text-soft">{t('share.note')}</p>
            {fresh ? (
                <div className="rounded-xl bg-good-wash px-4 py-3">
                    <p className="font-medium text-good">{t('share.ready')}</p>
                    <input
                        readOnly
                        className="field mt-2"
                        aria-label={t('share.address')}
                        value={fresh.url}
                        onFocus={(event) => event.target.select()}
                    />
                    <Button className="mt-3" onClick={() => void navigator.clipboard.writeText(fresh.url!).then(() => setCopied(true))}>
                        {t(copied ? 'common.copied' : 'common.copy')}
                    </Button>
                </div>
            ) : (
                <div className="flex flex-wrap items-end gap-3">
                    <label>
                        <span className="mb-1 block font-medium">{t('share.how_long')}</span>
                        <select className="field" value={days} onChange={(event) => setDays(event.target.value)}>
                            {['7', '30', '90', '365'].map((value) => (
                                <option key={value} value={value}>
                                    {t('share.days', { n: Number(value) })}
                                </option>
                            ))}
                        </select>
                    </label>
                    <Button disabled={busy !== null} onClick={() => void make()}>
                        {t('share.make')}
                    </Button>
                </div>
            )}
            {problem && (
                <p role="alert" className="font-medium text-stop">
                    {problem}
                </p>
            )}
            {links === null && <Waiting>{t('common.loading')}</Waiting>}
            {links && links.length > 0 && (
                <ul className="divide-y divide-line border-y border-line">
                    {links.map((link) => (
                        <li key={link.id} className="py-3">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    {link.works
                                        ? t('share.until', { date: date(link.expires_at) })
                                        : t(link.revoked_at ? 'share.stopped' : 'share.ended')}
                                    <span className="block text-sm text-soft">{t('share.views', { n: link.views })}</span>
                                </span>
                                {link.works && (
                                    <Button
                                        look="quiet"
                                        disabled={busy !== null}
                                        onClick={() =>
                                            void act('stop', () => api<ShareLink>('DELETE', `share-links/${link.id}`)).then((stopped) => {
                                                if (stopped) {
                                                    setLinks((old) => old!.map((one) => (one.id === stopped.id ? stopped : one)));
                                                    onLink(null);
                                                }
                                            })
                                        }
                                    >
                                        {t('share.stop')}
                                    </Button>
                                )}
                            </div>
                            {link.acknowledgements.map((receipt) => (
                                <p key={receipt.id} className="mt-1 text-sm wrap-anywhere">
                                    <strong>
                                        {t('share.received', { name: [receipt.name, receipt.organisation].filter(Boolean).join(', ') })}
                                    </strong>{' '}
                                    <span className="text-soft">{time(receipt.created_at)}</span>
                                    {receipt.note && <q className="block">{receipt.note}</q>}
                                </p>
                            ))}
                        </li>
                    ))}
                </ul>
            )}
            <div className="flex border-t border-line pt-3">
                <Sure
                    label={t('share.revoke')}
                    question={t('share.revoke_sure')}
                    onYes={async () => onRevoked(await api<Report>('POST', `reports/${report.id}/revoke`))}
                />
            </div>
        </div>
    );
}
